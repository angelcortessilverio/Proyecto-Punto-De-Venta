<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * Identidad global del registro. El id autoincremental puede repetirse entre la computadora local
 * y la nube; el UUID no, así que es lo que se usa para sincronizar sin chocar.
 */
trait ConUuid
{
    public static function bootConUuid(): void
    {
        static::creating(function ($model) {
            $model->uuid ??= (string) Str::uuid();
        });
    }
}
