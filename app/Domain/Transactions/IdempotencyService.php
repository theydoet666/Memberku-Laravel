<?php

namespace App\Domain\Transactions;

use App\Models\Business;
use App\Models\IdempotencyKey;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IdempotencyService
{
    /**
     * Execute a critical operation at most once for a given key.
     *
     * The idempotency row is inserted before the callback so concurrent
     * requests serialize on the unique constraint instead of both running.
     *
     * @param  array<string, mixed>  $payload
     */
    public function run(
        Business $business,
        ?User $actor,
        string $scope,
        string $key,
        array $payload,
        Closure $callback,
    ): mixed {
        $key = trim($key);

        if ($key === '' || mb_strlen($key) > 100) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency key wajib diisi dan maksimal 100 karakter.',
            ]);
        }

        $hash = $this->hash($payload);

        return DB::transaction(function () use ($business, $actor, $scope, $key, $hash, $callback): mixed {
            $existing = IdempotencyKey::query()
                ->where('business_id', $business->getKey())
                ->where('scope', $scope)
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $this->resolve($existing, $hash);
            }

            try {
                $record = IdempotencyKey::create([
                    'business_id' => $business->getKey(),
                    'user_id' => $actor?->getKey(),
                    'scope' => $scope,
                    'idempotency_key' => $key,
                    'request_hash' => $hash,
                    'expires_at' => now()->addDay(),
                    'created_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                $record = IdempotencyKey::query()
                    ->where('business_id', $business->getKey())
                    ->where('scope', $scope)
                    ->where('idempotency_key', $key)
                    ->lockForUpdate()
                    ->firstOrFail();

                return $this->resolve($record, $hash);
            }

            $resource = $callback();

            if (is_object($resource) && method_exists($resource, 'getKey')) {
                $record->forceFill([
                    'resource_type' => $resource::class,
                    'resource_id' => $resource->getKey(),
                    'response_code' => 200,
                ])->save();
            }

            return $resource;
        });
    }

    /**
     * @throws ValidationException
     */
    private function resolve(IdempotencyKey $record, string $hash): mixed
    {
        if (! $record->matches($hash)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency key sudah dipakai untuk permintaan yang berbeda.',
            ]);
        }

        $type = $record->resource_type;

        if ($type === null || $record->resource_id === null) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Permintaan dengan key ini sedang diproses. Coba lagi.',
            ]);
        }

        if (! class_exists($type)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Hasil permintaan sebelumnya tidak dapat dibaca.',
            ]);
        }

        $resource = $type::query()->whereKey($record->resource_id)->first();

        if ($resource === null) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Hasil permintaan sebelumnya tidak ditemukan.',
            ]);
        }

        return $resource;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function hash(array $payload): string
    {
        return hash('sha256', json_encode($this->normalize($payload), JSON_THROW_ON_ERROR));
    }

    private function normalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->normalize($item), $value);
        }

        ksort($value);

        return array_map(fn (mixed $item): mixed => $this->normalize($item), $value);
    }
}
