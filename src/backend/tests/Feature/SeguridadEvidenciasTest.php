<?php

namespace Tests\Feature;

use App\Models\{Area, Clasificacion, Edificio, Evidencia, Proveedor, Reclamo, Usuario};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SeguridadEvidenciasTest extends TestCase
{
    use RefreshDatabase;

    public function test_evidencia_normalizada_solo_para_roles_autorizados(): void
    {
        Storage::fake('evidencias');
        Storage::fake('public');
        $dueno = $this->usuario('11111111');
        $edificio = Edificio::create(['nombre' => 'Edificio', 'direccion' => 'Calle 1']);
        $area = Area::create(['nombre' => 'Entrada', 'edificio_id' => $edificio->id]);
        $tipo = Clasificacion::create(['clasificacion' => 'Mantenimiento']);
        $dueno->edificios()->attach($edificio->id);

        Sanctum::actingAs($dueno);
        $this->postJson('/api/reclamos', [
            'edificio_id' => $edificio->id,
            'area_id' => $area->id,
            'clasificacion_id' => $tipo->id,
            'description' => 'Falta iluminación en la entrada.',
            'photo' => UploadedFile::fake()->image('foto.png'),
        ])->assertCreated()->assertJsonMissingPath('reclamo.evidencia.ruta_archivo');

        $evidencia = Evidencia::sole();
        Storage::disk('evidencias')->assertExists($evidencia->ruta_archivo);
        Storage::disk('public')->assertMissing($evidencia->ruta_archivo);

        $url = "/api/evidencias/{$evidencia->id}";
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        Sanctum::actingAs($this->usuario('22222222'));
        $this->get($url)->assertNotFound();
        Sanctum::actingAs($this->usuario('33333333', 'administrativo'));
        $this->get($url)->assertOk();

        $proveedor = $this->proveedor();
        $evidencia->reclamo()->update(['proveedor_id' => $proveedor->id, 'estado' => 'aceptado']);
        Sanctum::actingAs($this->usuario('44444444', 'usuario_proveedor'));
        $this->get($url)->assertNotFound();

        $asignado = $this->usuario('55555555', 'usuario_proveedor');
        $asignado->update(['proveedor_id' => $proveedor->id]);
        Sanctum::actingAs($asignado);
        $this->get($url)->assertOk();
    }

    public function test_moderacion_respeta_el_estado_y_catalogo_limita_campos(): void
    {
        $dueno = $this->usuario('11111111');
        $administrativo = $this->usuario('22222222', 'administrativo');
        $edificio = Edificio::create(['nombre' => 'Edificio', 'direccion' => 'Calle 1']);
        $tipo = Clasificacion::create(['clasificacion' => 'Mantenimiento']);
        $proveedor = $this->proveedor();
        $reclamo = Reclamo::create([
            'edificio_id' => $edificio->id, 'usuario_cedula' => $dueno->cedula,
            'clasificacion_id' => $tipo->id, 'description' => 'Descripción original',
            'estado' => 'pendiente',
        ]);

        Sanctum::actingAs($administrativo);
        $this->getJson('/api/proveedores')->assertOk()->assertExactJson([
            ['id' => $proveedor->id, 'nombre' => 'Proveedor', 'estado' => 'Activo'],
        ]);
        $datos = ['description' => 'Nueva descripción', 'prioridad' => 'Normal', 'proveedor_id' => $proveedor->id];
        $this->putJson("/api/admin/reclamos/{$reclamo->id}", $datos)->assertOk();
        $this->assertSame('aceptado', $reclamo->fresh()->estado);
        $this->putJson("/api/admin/reclamos/{$reclamo->id}", $datos)->assertUnprocessable();
    }

    private function proveedor(): Proveedor
    {
        return Proveedor::create([
            'nombre' => 'Proveedor', 'razon_social' => 'Proveedor S.A.', 'rut' => '211003420017',
            'direccion' => 'Calle 2', 'telefono' => '43425678', 'email' => 'empresa@example.com',
            'contacto_responsable' => 'Responsable', 'telefono_contacto' => '098123456',
            'email_contacto' => 'contacto@example.com',
        ]);
    }

    private function usuario(string $cedula, string $rol = 'usuario_edificio'): Usuario
    {
        return Usuario::create([
            'cedula' => $cedula, 'nombre' => 'Usuario de prueba', 'password' => bcrypt('clave-de-prueba'),
            'rol' => $rol, 'activo' => true, 'politicas_aceptadas' => true,
        ]);
    }
}
