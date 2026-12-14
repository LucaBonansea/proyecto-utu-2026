# Despliegue seguro de SIRED

## Desarrollo local

Antes de iniciar el Compose de desarrollo, crear un `.env` en la raíz (está ignorado por Git) con una `APP_KEY` nueva y `MYSQL_ROOT_PASSWORD` propia. Generar la clave mediante Laravel o un generador criptográfico de 32 bytes en formato `base64:`. Para un volumen MySQL existente, cambiar la contraseña dentro de MySQL de forma controlada antes de cambiar la configuración; editar el fichero no cambia las credenciales del volumen. No borrar volúmenes para corregir un problema de autenticación.

## Producción

- Usar `compose.production.yaml` en vez del Compose de desarrollo. Configurar los secretos fuera del repositorio: `APP_KEY`, `MYSQL_ROOT_PASSWORD`, `MYSQL_USER` (no root) y `MYSQL_PASSWORD`; además, `APP_URL` como URL HTTPS y `SANCTUM_STATEFUL_DOMAINS` con el host autorizado, sin el esquema. Para una base ya inicializada, preparar el usuario de aplicación y sus permisos con el responsable de la base; MySQL no repite la inicialización del volumen.
- La entrada del Compose escucha únicamente en el loopback. Publicar el sitio **solo** a través de un proxy HTTPS con el host esperado, redirección de HTTP a HTTPS y certificados válidos. PHP-FPM y MySQL no publican puertos. No habilitar datos de prueba ni ejecutar el seeder de demo en producción.
- Antes de iniciar el tráfico, respaldar y verificar restauración, desplegar primero en pruebas y ejecutar las migraciones de Laravel de forma controlada. Si el entorno usó secretos del repositorio, rotarlos y revocar las sesiones existentes; revisar antes el impacto de rotar `APP_KEY` sobre otros datos cifrados.
- El backend requiere PHP con GD (JPEG, PNG y WebP). La app acepta esos formatos hasta 3000 × 3000 píxeles y guarda las nuevas imágenes como WebP.

## Evidencias de instalaciones existentes

- Conservar el volumen Docker `backend_storage`, que ahora se monta en el directorio privado. Los archivos mantienen su ruta relativa y sus registros no cambian. Antes de actualizar, respaldar y verificar el contenido del volumen y revisar que el usuario de PHP-FPM tenga permisos de lectura/escritura en él. Si se usa otro nombre de proyecto Compose, conectar explícitamente el volumen original durante la migración.
- En instalaciones sin ese volumen, copiar primero los archivos de `storage/app/public/reclamos` y `storage/app/public/evidencias` a las subcarpetas correspondientes de `storage/app/evidencias-privadas`. Comparar los totales o hashes y quitar el enlace anterior `public/storage` si existe; **no** volver a ejecutar `storage:link`. Retirar también cualquier copia de las fotos que haya quedado bajo la raíz pública y purgar cachés del proxy/CDN si se usaron.
- Las evidencias anteriores en formatos no admitidos, incluido SVG, no se sirven. Preservar los originales en el respaldo privado; normalizar las fotos que deban recuperarse y actualizar sus registros en una migración supervisada. No publicar los originales para que sigan visibles.
- Verificar con cuentas de prueba que cada rol autorizado pueda ver las fotos correspondientes y que no haya acceso mediante el antiguo directorio público.
