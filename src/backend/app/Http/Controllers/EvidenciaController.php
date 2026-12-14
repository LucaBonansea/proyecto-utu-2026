<?php

namespace App\Http\Controllers;

use App\Models\Evidencia;
use App\Services\ImagenEvidencia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class EvidenciaController extends Controller
{
    public function show(Request $request, Evidencia $evidencia)
    {
        $reclamo = $evidencia->reclamo()->with('proveedor')->firstOrFail();
        $usuario = $request->user();

        $permitido = $usuario->cedula === $reclamo->usuario_cedula
            || $usuario->rol === 'administrador'
            || ($usuario->rol === 'administrativo' && $reclamo->estado === 'pendiente')
            || ($usuario->rol === 'usuario_proveedor'
                && $usuario->proveedor_id
                && (int) $usuario->proveedor_id === (int) $reclamo->proveedor_id
                && $reclamo->proveedor?->estado === 'Activo');

        abort_unless($permitido, 404);

        $ruta = $evidencia->ruta_archivo;
        abort_unless(preg_match('~\A(?:reclamos|evidencias)/[a-zA-Z0-9._-]+\.(?:jpe?g|png|webp)\z~i', $ruta), 404);
        $disco = Storage::disk('evidencias');
        abort_unless($disco->exists($ruta), 404);

        $datos = @getimagesize($disco->path($ruta));
        $mime = $datos ? ImagenEvidencia::TIPOS[$datos[2]] ?? null : null;
        abort_unless($mime, 404);

        return response()->file($disco->path($ruta), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
