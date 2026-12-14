<?php

namespace App\Http\Controllers;

use App\Services\NotificacionService;
use App\Services\ReclamoService;
use Illuminate\Http\Request;
use App\Models\Reclamo;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ReclamoController extends Controller
{
    public function index(
        Request $request,
        ReclamoService $reclamoService
    ) {
        $datos = $request->validate([
            'page' => [
                'sometimes',
                'integer',
                'min:1'
            ],
            'filtro' => [
                'sometimes',
                'string',
                'in:todos,resueltos,proceso'
            ],
        ]);

        $reclamos = $reclamoService->obtenerPorUsuario(
            $request->user()->cedula,
            $datos['filtro'] ?? 'todos',
            12
        );
        $estadisticas = $reclamoService->obtenerEstadisticasPorUsuario(
            $request->user()->cedula
        );

        return response()->json([
            'reclamos' => $reclamos->items(),
            'estadisticas' => $estadisticas,
            'paginacion' => [
                'pagina_actual' => $reclamos->currentPage(),
                'ultima_pagina' => $reclamos->lastPage(),
                'por_pagina' => $reclamos->perPage(),
                'total' => $reclamos->total(),
                'desde' => $reclamos->firstItem(),
                'hasta' => $reclamos->lastItem(),
            ],
        ], 200);
    }

    public function show(
        Request $request,
        int $id,
        ReclamoService $reclamoService
    ) {
        $reclamo = $reclamoService->obtenerUnoPorUsuario(
            $id,
            $request->user()->cedula
        );

        return response()->json([
            'reclamo' => $reclamo,
            'estadisticas' => $reclamoService->obtenerEstadisticasPorUsuario(
                $request->user()->cedula
            ),
        ]);
    }

    public function store(
        Request $request,
        ReclamoService $reclamoService,
        NotificacionService $notificacionService
    ) {
        $datos = $request->validate([
            'edificio_id' => [
                'required',
                'integer',
                'exists:edificios,id'
            ],

            'description' => [
                'required',
                'string',
                'max:200'
            ],

            'clasificacion_id' => [
                'required',
                'integer',
                'exists:clasificaciones,id'
            ],

            'area_id' => [
                'required',
                'integer',
                'exists:areas,id'
            ],

            'photo' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'dimensions:max_width=3000,max_height=3000',
                'max:10000'
            ],
        ]);

        $edificioPerteneceAlUsuario = $request->user()
            ->edificios()
            ->whereKey($datos['edificio_id'])
            ->exists();

        if (!$edificioPerteneceAlUsuario) {
            return response()->json([
                'message' => 'El edificio seleccionado no pertenece al usuario.',
            ], 403);
        }

        if ($reclamoService->existeDuplicadoActivo(
            $datos,
            $request->user()->cedula
        )) {
            return response()->json([
                'message' => 'Ya existe un reclamo activo con la misma descripción, edificio y clasificación.',
            ], 422);
        }

        $areaPerteneceAlEdificio = \App\Models\Area::where('id', $datos['area_id'])
            ->where('edificio_id', $datos['edificio_id'])
            ->exists();

        if (!$areaPerteneceAlEdificio) {
            return response()->json([
                'message' => 'El área seleccionada no pertenece al edificio.'
            ], 422);
        }

        $reclamo = $reclamoService->crear(
            $datos,
            $request->user()->cedula
        );

        $notificacionService->crear(
            $request->user()->cedula,
            'Reclamo recibido',
            'Tu reclamo fue registrado correctamente.',
            'reclamo_creado',
            $reclamo->id
        );

        return response()->json([
            'message' => 'Reclamo creado correctamente',
            'reclamo' => $reclamo,
        ], 201);
    }

    public function destroy(
        Request $request,
        int $id,
        NotificacionService $notificacionService
    ) {
        $rutasEvidencias = DB::transaction(function () use (
            $request,
            $id,
            $notificacionService
        ) {
            $reclamo = Reclamo::query()
                ->with('evidencias')
                ->lockForUpdate()
                ->findOrFail($id);

            if ($reclamo->usuario_cedula !== $request->user()->cedula) {
                abort(403, 'No autorizado');
            }

            if ($reclamo->estado !== 'pendiente') {
                abort(422, 'Solo se puede cancelar un reclamo que esté enviado.');
            }

            $rutas = $reclamo->evidencias
                ->pluck('ruta_archivo')
                ->filter()
                ->values()
                ->all();

            $notificacionService->eliminarDeReclamo(
                $reclamo->id,
                $request->user()->cedula,
                'reclamo_creado'
            );

            $reclamo->delete();

            return $rutas;
        });

        if ($rutasEvidencias !== []) {
            Storage::disk('evidencias')->delete($rutasEvidencias);
        }

        return response()->json([
            'message' => 'Reclamo cancelado correctamente.',
        ], 200);
    }

    public function indexAdmin(
        Request $request,
        ReclamoService $reclamoService
    ) {
        $usuario = $request->user();

        if (
            $usuario->rol !== 'administrador' &&
            $usuario->rol !== 'administrativo'
        ) {
            return response()->json([
                'message' => 'No autorizado'
            ], 403);
        }

        if ($usuario->rol === 'administrador' && $request->has('page')) {
            $datos = $request->validate([
                'page' => ['required', 'integer', 'min:1'],
                'busqueda' => ['sometimes', 'nullable', 'string', 'max:100'],
                'estado' => ['sometimes', 'string', Rule::in([
                    'todos',
                    'pendiente',
                    'aceptado',
                    'en_proceso',
                    'completado',
                    'finalizacion_confirmada',
                    'rechazada',
                ])],
            ]);

            $reclamos = $reclamoService->obtenerParaAdministracion(
                isset($datos['busqueda']) ? trim($datos['busqueda']) : null,
                $datos['estado'] ?? 'todos'
            );

            return response()->json([
                'reclamos' => $reclamos->items(),
                'paginacion' => [
                    'pagina_actual' => $reclamos->currentPage(),
                    'ultima_pagina' => $reclamos->lastPage(),
                    'por_pagina' => $reclamos->perPage(),
                    'total' => $reclamos->total(),
                    'desde' => $reclamos->firstItem(),
                    'hasta' => $reclamos->lastItem(),
                ],
            ], 200);
        }

        if ($usuario->rol === 'administrativo') {
            $request->validate([
                'page' => ['sometimes', 'integer', 'min:1'],
            ]);
            $reclamos = $reclamoService->obtenerPendientes();

            return response()->json([
                'reclamos' => $reclamos->items(),
                'paginacion' => [
                    'pagina_actual' => $reclamos->currentPage(),
                    'ultima_pagina' => $reclamos->lastPage(),
                    'por_pagina' => $reclamos->perPage(),
                    'total' => $reclamos->total(),
                    'desde' => $reclamos->firstItem(),
                    'hasta' => $reclamos->lastItem(),
                ],
            ], 200);
        }

        $reclamos = $reclamoService->obtenerTodos();

        return response()->json([
            'reclamos' => $reclamos
        ], 200);
    }


    public function actualizar(Request $request, int $id, NotificacionService $notificacionService)
    {
        abort_unless($request->user()->rol === 'administrativo', 403, 'No autorizado');

        $datos = $request->validate([
            'description' => ['required', 'string', 'max:200'],
            'prioridad' => ['required', 'string', 'in:Normal,Urgente'],
            'proveedor_id' => ['required', 'integer', Rule::exists('proveedores', 'id')->where('estado', 'Activo')],
        ]);

        $reclamo = DB::transaction(function () use ($id, $datos, $notificacionService) {
            $reclamo = Reclamo::query()->lockForUpdate()->findOrFail($id);
            abort_unless($reclamo->estado === 'pendiente', 422, 'Solo se pueden asignar reclamos pendientes.');

            $proveedor = \App\Models\Proveedor::query()->lockForUpdate()->find($datos['proveedor_id']);
            abort_unless($proveedor?->estado === 'Activo', 422, 'El proveedor ya no está activo.');

            $reclamo->update([
                'description' => $datos['description'],
                'prioridad' => $datos['prioridad'],
                'proveedor_id' => $proveedor->id,
                'estado' => 'aceptado',
            ]);

            $notificacionService->crear(
                $reclamo->usuario_cedula, 'Reclamo aceptado',
                'Tu reclamo fue revisado y asignado a un proveedor.',
                'reclamo_aceptado', $reclamo->id
            );

            $cuenta = Usuario::query()->where('proveedor_id', $proveedor->id)
                ->where('rol', 'usuario_proveedor')->where('activo', true)->first();
            if ($cuenta) {
                $notificacionService->crear(
                    $cuenta->cedula, 'Nuevo trabajo asignado', 'Tenés un nuevo reclamo asignado.',
                    'nuevo_trabajo_asignado', $reclamo->id
                );
            }

            return $reclamo->load(['usuario', 'edificio', 'clasificacion', 'evidencia', 'proveedor', 'area']);
        });

        return response()->json([
            'message' => 'Reclamo actualizado correctamente',
            'reclamo' => $reclamo,
        ]);
    }

    public function confirmarFinalizacion(
    Request $request,
    int $id,
    NotificacionService $notificacionService
) {
    $reclamo = Reclamo::findOrFail($id);

    if ($reclamo->usuario_cedula !== $request->user()->cedula) {
        return response()->json([
            'message' => 'No autorizado'
        ], 403);
    }

    if ($reclamo->estado !== 'completado') {
        return response()->json([
            'message' => 'El reclamo no está pendiente de confirmación'
        ], 422);
    }

    $reclamo->update([
        'estado' => 'finalizacion_confirmada',
        'motivo_rechazo' => null,
    ]);

    $notificacionService->crear(
        $reclamo->usuario_cedula,
        'Reclamo finalizado',
        'La solución quedó confirmada.',
        'finalizacion_confirmada',
        $reclamo->id
    );

    $reclamo->load([
        'usuario',
        'edificio',
        'clasificacion',
        'evidencia',
        'proveedor',
        'area'
    ]);

    return response()->json([
        'message' => 'Finalización confirmada correctamente',
        'reclamo' => $reclamo,
    ], 200);
}

public function rechazarFinalizacion(
    Request $request,
    int $id,
    NotificacionService $notificacionService
) {
    $reclamo = Reclamo::findOrFail($id);

    if ($reclamo->usuario_cedula !== $request->user()->cedula) {
        return response()->json([
            'message' => 'No autorizado'
        ], 403);
    }

    if ($reclamo->estado !== 'completado') {
        return response()->json([
            'message' => 'El reclamo no está pendiente de confirmación'
        ], 422);
    }

    $datos = $request->validate([
        'motivo_rechazo' => [
            'required',
            'string',
            'max:500'
        ],
    ]);

    $reclamo->update([
        'estado' => 'rechazada',
        'motivo_rechazo' => $datos['motivo_rechazo'],
    ]);

    if ($reclamo->proveedor_id) {
        $proveedorUsuario = Usuario::where('proveedor_id', $reclamo->proveedor_id)->first();
        if ($proveedorUsuario) {
            $notificacionService->crear(
                $proveedorUsuario->cedula,
                'Solución rechazada',
                'El usuario rechazó la solución. Revisá el motivo.',
                'reclamo_rechazado',
                $reclamo->id
            );
        }
    }

    $reclamo->load([
        'usuario',
        'edificio',
        'clasificacion',
        'evidencia',
        'proveedor',
        'area'
    ]);

    return response()->json([
        'message' => 'Finalización rechazada correctamente',
        'reclamo' => $reclamo,
    ], 200);
}
}
