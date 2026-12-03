<?php

namespace App\Models\Concerns;

use App\Models\Bitacora;
use Illuminate\Support\Facades\Auth;

/**
 * Llena creado_por / modificado_por con el usuario del panel
 * y registra cada alta, cambio o baja en la bitácora.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::creating(function ($model) {
            $id = static::usuarioPanelId();
            if ($id && $model->usaColumnasAuditoria()) {
                $model->creado_por ??= $id;
                $model->modificado_por ??= $id;
            }
        });

        static::updating(function ($model) {
            $id = static::usuarioPanelId();
            if ($id && $model->usaColumnasAuditoria()) {
                $model->modificado_por = $id;
            }
        });

        static::created(fn ($model) => $model->registrarBitacora('crear', null, $model->getAttributes()));

        static::updated(function ($model) {
            $cambios = $model->getChanges();
            $cambios = array_diff_key($cambios, array_flip(array_merge(['modificado_en', 'modificado_por'], $model->camposSinBitacora())));
            if (empty($cambios)) {
                return;
            }
            $antes = array_intersect_key($model->getOriginal(), $cambios);
            $model->registrarBitacora('editar', $antes, $cambios);
        });

        static::deleted(fn ($model) => $model->registrarBitacora('borrar', $model->getOriginal(), null));
    }

    protected static function usuarioPanelId(): ?int
    {
        return Auth::guard('web')->id();
    }

    /** Campos cuyo cambio no se anota en bitácora (ya quedan en otro historial). */
    public function camposSinBitacora(): array
    {
        return [];
    }

    /** Las tablas sin creado_por/modificado_por sobrescriben esto con false. */
    public function usaColumnasAuditoria(): bool
    {
        return true;
    }

    protected function registrarBitacora(string $accion, ?array $antes, ?array $despues): void
    {
        $ocultos = array_flip($this->getHidden());

        Bitacora::create([
            'usuario_id' => static::usuarioPanelId(),
            'tabla' => $this->getTable(),
            'registro_id' => $this->getKey(),
            'accion' => $accion,
            'valores_antes' => $antes ? array_diff_key($antes, $ocultos) : null,
            'valores_despues' => $despues ? array_diff_key($despues, $ocultos) : null,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }
}
