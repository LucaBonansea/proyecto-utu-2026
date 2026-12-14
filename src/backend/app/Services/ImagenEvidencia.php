<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ImagenEvidencia
{
    public const TIPOS = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
    ];

    public static function guardar(UploadedFile $archivo, string $directorio, string $campo): string
    {
        $origen = $archivo->getPathname();
        $datos = @getimagesize($origen);
        if (!$datos || !isset(self::TIPOS[$datos[2]]) || $datos[0] > 3000 || $datos[1] > 3000) {
            throw ValidationException::withMessages([$campo => 'Elegí una imagen JPG, PNG o WebP de hasta 3000 × 3000 píxeles.']);
        }

        $imagen = match ($datos[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($origen),
            IMAGETYPE_PNG => @imagecreatefrompng($origen),
            IMAGETYPE_WEBP => @imagecreatefromwebp($origen),
        };
        if (!$imagen) {
            throw ValidationException::withMessages([$campo => 'No se pudo leer la imagen.']);
        }

        $salida = tmpfile();
        if (!$salida) {
            throw new \RuntimeException('No se pudo preparar el archivo temporal.');
        }

        try {
            if (!imagewebp($imagen, stream_get_meta_data($salida)['uri'], 85) || fstat($salida)['size'] === 0) {
                throw new \RuntimeException('No se pudo normalizar la imagen.');
            }
            rewind($salida);
            $ruta = $directorio.'/'.Str::uuid().'.webp';
            Storage::disk('evidencias')->put($ruta, $salida);

            return $ruta;
        } finally {
            if (is_resource($salida)) {
                fclose($salida);
            }
        }
    }
}
