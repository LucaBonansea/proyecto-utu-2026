import {
    crearReclamo,
    obtenerAreasPorEdificio,
    obtenerClasificaciones,
    obtenerEdificios
} from "../services/reclamos-service.js";
import { notify } from "../utils/toast.js?v=20261016-1";

/**
 * VISTA DE CREACIÓN DE RECLAMOS (parte de Emanuel)
 * third_view() dibuja el formulario dentro de #main. Luego carga:
 * - GET /api/clasificaciones
 * - GET /api/mis-edificios
 * - GET /api/edificios/{id}/areas
 * Al enviar: valida -> crea FormData -> POST /api/reclamos -> muestra resultado.
 */
export class Nuevo_reclamos {
    constructor($btn_home_top, $btn_home, Main, volverAInicio) {
        this.$btn_home_top = $btn_home_top;
        this.$btn_home = $btn_home;
        this.Main = Main;
        this.volverAInicio = volverAInicio;
        this.ultimoMensajeToast = "";
    }

    third_view() {
        // SPA simple: reemplaza #main sin navegar hacia otro archivo HTML.
        this.$btn_home.classList.remove("active");
        this.$btn_home_top.classList.remove("active");
        this.Main.innerHTML =  `
        <div class="div-inicial">
            <h2>Nuevo Reclamo</h2>
        </div>


        <input
            type="file"
            id="archivo"
            class="input-subir"
            accept="image/jpeg,image/png,image/webp"
            hidden
        >

        <section class="top-new-reclamo reclamo-nuevo-evidencia">
            <label for="archivo" class="icono-subir" aria-live="polite">
                <span class="material-symbols-outlined">add_photo_alternate</span>
                <span class="texto-evidencia">Sube aquí tu evidencia</span>
                <span class="evidencia-cargada" hidden>
                    <span class="texto-evidencia-cargada">Imagen cargada</span>
                </span>
                <button class="nombre-archivo-evidencia" type="button" hidden aria-label="Ver imagen cargada"></button>
                <button class="eliminar-evidencia" type="button" hidden aria-label="Eliminar imagen cargada" title="Eliminar imagen">×</button>
            </label>
            <img class="vista-evidencia" alt="Vista previa de la evidencia" hidden>
            <label class="descripcion">
                <span class="material-symbols-outlined">description</span>
                <div class="textarea-box">
                    <textarea
                        id="descripcion"
                        maxlength="200"
                        placeholder="Describe el problema..."
                        rows="1"></textarea>
                    <span id="contador">0 / 200</span>
                </div>
            </label>
        </section>
        <section class="tipo-reclamo">
            <label for="tipo-reclamo" class="tipo-reclamo-label">
                Tipo de reclamo
            </label>

            <select id="tipo-reclamo" name="clasificacion_id" required>
                <option value="" selected disabled>
                    Cargando clasificaciones...
                </option>
            </select>
        </section>

        <label for="edificio" class="tipo-reclamo-label">Edificio</label>

        <select id="edificio" required>
            <option value="" selected disabled>
                Cargando edificios...
            </option>
        </select>

        <label for="area" class="tipo-reclamo-label">Área</label>

        <select id="area" required disabled>
            <option value="" selected disabled>
                Selecciona primero un edificio
            </option>
        </select>

        
        <section class="bottom-new-reclamo">
            <button class="enviarReclamo">Enviar Reclamo</button>
        </section>`;

        // Los nodos deben existir antes de consultarlos y conectar sus eventos.
        this.cargar_clasificaciones();
        this.cargar_edificios();
        this.preparar_selector_areas();
        this.subir_foto();
        this.enviar_reclamo();
    }

    async cargar_clasificaciones() {
        const select = document.getElementById("tipo-reclamo");

        try {
            const response = await obtenerClasificaciones();


            if (!response.ok) {
                throw new Error("Error al obtener las clasificaciones");
            }

            const clasificaciones = await response.json();

            select.innerHTML = `
                <option value="" selected disabled>
                    Selecciona el tipo de reclamo
                </option>
            `;

            clasificaciones.forEach(clasificacion => {
                const option = document.createElement("option");

                option.value = clasificacion.id;
                option.textContent = clasificacion.clasificacion;

                select.appendChild(option);
            });

        } catch (error) {
            console.error("Error al cargar clasificaciones:", error);

            select.innerHTML = `
                <option value="" selected disabled>
                    Error al cargar clasificaciones
                </option>
            `;
        }
    }

    async cargar_edificios() {
        const select = document.getElementById("edificio");

        try {
            const response = await obtenerEdificios();

            if (!response.ok) {
                throw new Error("Error al obtener edificios");
            }

            const edificios = await response.json();

            select.innerHTML = `
                <option value="" selected disabled>
                    Selecciona tu edificio
                </option>
            `;

            edificios.forEach(edificio => {
                const option = document.createElement("option");

                option.value = edificio.id;
                option.textContent = edificio.nombre;

                select.appendChild(option);
            });

        } catch (error) {
            console.error("Error al cargar los edificios:", error);

            select.innerHTML = `
                <option value="" selected disabled>
                    Error al cargar los edificios
                </option>
            `;
        }
    }

    preparar_selector_areas() {
        const selectEdificio = document.getElementById("edificio");
        const selectArea = document.getElementById("area");

        selectEdificio.addEventListener("change", () => {
            const edificioId = selectEdificio.value;

            selectArea.disabled = true;
            selectArea.innerHTML = `
                <option value="" selected disabled>
                    Cargando áreas...
                </option>
            `;

            // El segundo selector depende del edificio elegido.
            this.cargar_areas(edificioId);
        });
    }

    async cargar_areas(edificioId) {
        const selectEdificio = document.getElementById("edificio");
        const selectArea = document.getElementById("area");

        try {
            const response = await obtenerAreasPorEdificio(edificioId);

            if (!response.ok) {
                throw new Error("Error al obtener las áreas");
            }

            const areas = await response.json();

            // Descarta una respuesta vieja si el usuario cambió mientras cargaba.
            if (selectEdificio.value !== String(edificioId)) {
                return;
            }

            if (areas.length === 0) {
                selectArea.innerHTML = `
                    <option value="" selected disabled>
                        Este edificio no tiene áreas registradas
                    </option>
                `;
                return;
            }

            selectArea.innerHTML = `
                <option value="" selected disabled>
                    Selecciona el área del edificio
                </option>
            `;

            areas.forEach(area => {
                const option = document.createElement("option");

                option.value = area.id;
                option.textContent = area.nombre;

                selectArea.appendChild(option);
            });

            selectArea.disabled = false;
        } catch (error) {
            console.error("Error al cargar las áreas:", error);

            if (selectEdificio.value !== String(edificioId)) {
                return;
            }

            selectArea.innerHTML = `
                <option value="" selected disabled>
                    Error al cargar las áreas
                </option>
            `;
        }
    }



    descripcion_eventos() {
        const descripcion = document.getElementById("descripcion");
        const contador = document.getElementById("contador");
        const contenedor = descripcion.closest(".descripcion");

        descripcion.addEventListener("focus", () => {
            contador.style.visibility = "visible";
            contenedor.classList.add("enfocado");
        });

        descripcion.addEventListener("blur", () => {
            contador.style.visibility = "hidden";
            contenedor.classList.remove("enfocado");
        });

        descripcion.addEventListener("input", () => {
            descripcion.style.height = "auto";
            descripcion.style.height = `${descripcion.scrollHeight}px`;
            contador.textContent = `${descripcion.value.length} / 200`;
            contador.style.color = descripcion.value.length >= 180 ? "#e53935" : "#777";
        });
    }

    subir_foto() {
        const inputSubir = document.querySelector(".input-subir");
        const etiqueta = document.querySelector(".icono-subir");
        const textoEvidencia = etiqueta.querySelector(".texto-evidencia");
        const evidenciaCargada = etiqueta.querySelector(".evidencia-cargada");
        const nombreArchivo = etiqueta.querySelector(".nombre-archivo-evidencia");
        const eliminarArchivo = etiqueta.querySelector(".eliminar-evidencia");
        const vista = document.querySelector(".vista-evidencia");
        // URL local temporal para previsualizar; aún no llegó al backend.
        let urlImagen = null;

        const cerrarVista = () => {
            vista.hidden = true;
            vista.removeAttribute("src");
            nombreArchivo.setAttribute("aria-expanded", "false");
        };

        const alternarVista = (evento) => {
            evento.preventDefault();
            evento.stopPropagation();
            if (vista.hidden && urlImagen) {
                vista.src = urlImagen;
                vista.hidden = false;
                nombreArchivo.setAttribute("aria-expanded", "true");
            } else {
                cerrarVista();
            }
        };

        nombreArchivo.addEventListener("click", alternarVista);
        eliminarArchivo.addEventListener("click", (evento) => {
            evento.preventDefault();
            evento.stopPropagation();
            inputSubir.value = "";
            inputSubir.dispatchEvent(new Event("change", { bubbles: true }));
        });
        document.addEventListener("click", (evento) => {
            if (!vista.contains(evento.target) && !nombreArchivo.contains(evento.target)) cerrarVista();
        });

        inputSubir.addEventListener("change", () => {
            const archivo = inputSubir.files[0];
            cerrarVista();
            if (urlImagen) URL.revokeObjectURL(urlImagen);
            urlImagen = null;

            if (!archivo) {
                textoEvidencia.hidden = false;
                evidenciaCargada.hidden = true;
                nombreArchivo.hidden = true;
                eliminarArchivo.hidden = true;
                etiqueta.classList.remove("imagen-cargada");
                return;
            }

            if (!this.esArchivoImagen(archivo)) {
                notify.warning("Solo se permiten archivos de imagen.");
                inputSubir.value = "";
                textoEvidencia.hidden = false;
                evidenciaCargada.hidden = true;
                nombreArchivo.hidden = true;
                eliminarArchivo.hidden = true;
                etiqueta.classList.remove("imagen-cargada");
                return;
            }

            urlImagen = URL.createObjectURL(archivo);
            textoEvidencia.hidden = true;
            evidenciaCargada.hidden = false;
            nombreArchivo.textContent = archivo.name;
            nombreArchivo.title = "Toca para ver la imagen";
            nombreArchivo.setAttribute("aria-expanded", "false");
            nombreArchivo.hidden = false;
            eliminarArchivo.hidden = false;
            etiqueta.classList.add("imagen-cargada");
        });
    }
    esArchivoImagen(archivo) {
        return ["image/jpeg", "image/png", "image/webp"].includes(archivo.type);
    }

enviar_reclamo() {
    const boton = document.querySelector(".enviarReclamo");

    boton.addEventListener("click", async () => {
        const archivo =
            document.getElementById("archivo").files[0];

        const descripcion =
            document.getElementById("descripcion").value.trim();

        const clasificacion_id =
            document.getElementById("tipo-reclamo").value;

        const edificio_id =
            document.getElementById("edificio").value;

        const area_id =
            document.getElementById("area").value;

        // Validaciones de experiencia de usuario; Laravel vuelve a validar.
        if (!archivo) {
            this.mostrarToast(
                "error",
                "Debes subir una foto como evidencia."
            );
            return;
        }

        if (!this.esArchivoImagen(archivo)) {
            this.mostrarToast(
                "error",
                "El archivo debe ser una imagen."
            );
            return;
        }

        if (archivo.size > 10 * 1024 * 1024) {
            this.mostrarToast(
                "error",
                "La imagen no puede superar los 10 MB."
            );
            return;
        }

        if (!descripcion) {
            this.mostrarToast(
                "error",
                "Debes escribir una descripciÃ³n."
            );
            return;
        }

        if (!clasificacion_id) {
            this.mostrarToast(
                "error",
                "Debes seleccionar una clasificaciÃ³n."
            );
            return;
        }

        if (!edificio_id) {
            this.mostrarToast(
                "error",
                "Debes seleccionar un edificio."
            );
            return;
        }

        if (!area_id) {
            this.mostrarToast(
                "error",
                "Debes seleccionar un área."
            );
            return;
        }

        try {
            boton.disabled = true;
            boton.textContent = "Enviando...";

            // FormData transporta los campos y la foto como multipart/form-data.
            const formData = new FormData();

            formData.append(
                "description",
                descripcion
            );

            formData.append(
                "clasificacion_id",
                clasificacion_id
            );

            formData.append(
                "edificio_id",
                edificio_id
            );

            formData.append(
                "area_id",
                area_id
            );

            formData.append(
                "photo",
                archivo
            );

            // Servicio -> CSRF -> POST /api/reclamos -> ReclamoController::store().
            const response = await crearReclamo(formData);

            const data = await response.json();

            console.log(
                "STATUS:",
                response.status
            );

            console.log(
                "RESPUESTA:",
                data
            );

            if (!response.ok) {

                if (response.status === 401) {
                    this.mostrarToast(
                        "error",
                        "Tu sesiÃ³n expirÃ³. Inicia sesiÃ³n nuevamente."
                    );

                    setTimeout(() => {
                        window.location.replace("./index.html");
                    }, 1500);

                    return;
                }

                if (response.status === 419) {
                    this.mostrarToast(
                        "error",
                        "La sesiÃ³n de seguridad expirÃ³."
                    );

                    return;
                }

                if (response.status === 422) {
                    this.mostrarToast(
                        "error",
                        data.message ||
                        "Hay datos invÃ¡lidos en el reclamo."
                    );

                    return;
                }

                this.mostrarToast(
                    "error",
                    data.message ||
                    "No se pudo crear el reclamo."
                );

                return;
            }

            this.mostrarToast(
                "success",
                "Reclamo creado correctamente."
            );

            if (this.volverAInicio) {
                await this.volverAInicio();
            }

        } catch (error) {
            console.error(
                "Error creando reclamo:",
                error
            );

            this.mostrarToast(
                "error",
                "No se pudo conectar con el servidor."
            );

        } finally {
            boton.disabled = false;
            boton.textContent = "Enviar Reclamo";
        }
    });
}


    mostrarToast(tipo, mensaje) {
    if (mensaje === this.ultimoMensajeToast) {
        return;
    }

    this.ultimoMensajeToast = mensaje;

    if (tipo === "success") {
        notify.success(mensaje, { duration: 2000 });
    }

    if (tipo === "error") {
        notify.error(mensaje);
    }

    setTimeout(() => {
        if (this.ultimoMensajeToast === mensaje) {
            this.ultimoMensajeToast = "";
        }
    }, 4000);
}
}
