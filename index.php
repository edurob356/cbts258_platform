<?php
/**
 * PLATAFORMA EDUCATIVA TEA - SISTEMA COMPLETO INTEGRADO
 * Incluye: Sistema dual (Tutores/Estudiantes) + Juegos Educativos + Calificaciones Progresivas + Materiales Especializados TEA
 * Archivo único: index.php
 * Versión: 4.0 - Con Materiales Adaptados TEA
 */

session_start();

// ============================================
// CONFIGURACIÓN DE BASE DE DATOS
// ============================================
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'atea');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die("Error de conexión: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

// ============================================
// FUNCIONES DE VALIDACIÓN
// ============================================

function validarEmail($email) {
    $patron = '/^[a-zA-Z0-9._-]+@cbtis258\.edu\.mx$/';
    return preg_match($patron, $email);
}

function validarTelefono($telefono) {
    $patron = '/^[0-9]{10}$/';
    return preg_match($patron, $telefono);
}

function validarPassword($password) {
    if (strlen($password) < 8) return false;
    if (!preg_match('/[A-Z]/', $password)) return false;
    if (!preg_match('/[a-z]/', $password)) return false;
    if (!preg_match('/[0-9]/', $password)) return false;
    return true;
}

function validarNombre($nombre) {
    $patron = '/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]{2,}$/';
    return preg_match($patron, $nombre);
}

// ============================================
// FUNCIONES HELPER
// ============================================

function obtenerUsuarios($conn, $id_tutor) {
    $sql = "SELECT u.*, t.nombre AS tutor_nombre, t.email AS tutor_email, t.telefono
            FROM USUARIO u
            JOIN TUTOR t ON u.id_tutor = t.id_tutor
            WHERE u.activo = TRUE AND u.id_tutor = ?
            ORDER BY u.nombre";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id_tutor);
    $stmt->execute();
    return $stmt->get_result();
}

function obtenerMaterias($conn) {
    $sql = "SELECT * FROM MATERIA ORDER BY nombre_materia";
    return $conn->query($sql);
}

function obtenerCalificacionesUsuario($conn, $id_usuario) {
    $sql = "SELECT cm.*, m.nombre_materia, m.icono
            FROM CALIFICACION_MATERIA cm
            JOIN MATERIA m ON cm.id_materia = m.id_materia
            WHERE cm.id_usuario = ?
            ORDER BY cm.fecha_evaluacion DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id_usuario);
    $stmt->execute();
    return $stmt->get_result();
}

function obtenerMaterialesTEA($conn, $grado_escolar = null, $filtro_materia = null, $busqueda = null) {
    $sql = "SELECT mat.*, m.nombre_materia, m.icono
            FROM MATERIAL mat
            JOIN MATERIA m ON mat.id_materia = m.id_materia
            WHERE mat.activo = TRUE";
   
    if ($grado_escolar) {
        $sql .= " AND mat.grado_objetivo = '" . $conn->real_escape_string($grado_escolar) . "'";
    }
    
    if ($filtro_materia && $filtro_materia != 'todas') {
        $sql .= " AND mat.id_materia = " . intval($filtro_materia);
    }
   
    if ($busqueda) {
        $sql .= " AND mat.titulo LIKE '%" . $conn->real_escape_string($busqueda) . "%'";
    }
   
    $sql .= " ORDER BY mat.grado_objetivo, mat.fecha_creacion DESC";
    return $conn->query($sql);
}

function obtenerJuegos($conn) {
    $sql = "SELECT * FROM JUEGO_INTERACTIVO WHERE activo = TRUE ORDER BY nombre_juego";
    return $conn->query($sql);
}

function obtenerCalificacionesJuego($conn, $id_usuario) {
    $sql = "SELECT cj.*, j.nombre_juego, j.categoria, j.nivel_dificultad
            FROM CALIFICACION_JUEGO cj
            JOIN JUEGO_INTERACTIVO j ON cj.id_juego = j.id_juego
            WHERE cj.id_usuario = ?
            ORDER BY cj.fecha_juego DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id_usuario);
    $stmt->execute();
    return $stmt->get_result();
}

function obtenerEstadisticas($conn, $id_tutor) {
    $stats = [];
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM USUARIO WHERE activo = TRUE AND id_tutor = ?");
    $stmt->bind_param("i", $id_tutor);
    $stmt->execute();
    $stats['total_estudiantes'] = $stmt->get_result()->fetch_assoc()['total'];
    
    $stats['total_materias'] = $conn->query("SELECT COUNT(*) as total FROM MATERIA")->fetch_assoc()['total'];
    $stats['total_materiales'] = $conn->query("SELECT COUNT(*) as total FROM MATERIAL WHERE activo = TRUE")->fetch_assoc()['total'];
    
    $stmt = $conn->prepare("SELECT AVG(cm.calificacion) as promedio 
                           FROM CALIFICACION_MATERIA cm 
                           JOIN USUARIO u ON cm.id_usuario = u.id_usuario 
                           WHERE u.id_tutor = ?");
    $stmt->bind_param("i", $id_tutor);
    $stmt->execute();
    $stats['promedio_general'] = $stmt->get_result()->fetch_assoc()['promedio'] ?? 0;
    
    return $stats;
}

function obtenerInfoTutor($conn, $id_tutor) {
    $stmt = $conn->prepare("SELECT * FROM TUTOR WHERE id_tutor = ?");
    $stmt->bind_param("i", $id_tutor);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

function obtenerInfoEstudiante($conn, $id_usuario) {
    $stmt = $conn->prepare("SELECT u.*, t.nombre as tutor_nombre, t.apellido as tutor_apellido 
                           FROM USUARIO u 
                           LEFT JOIN TUTOR t ON u.id_tutor = t.id_tutor 
                           WHERE u.id_usuario = ?");
    $stmt->bind_param("i", $id_usuario);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

function obtenerComunicados($conn, $id_tutor) {
    $stmt = $conn->prepare("SELECT * FROM COMUNICADO WHERE id_tutor = ? AND activo = TRUE ORDER BY fecha_creacion DESC");
    $stmt->bind_param("i", $id_tutor);
    $stmt->execute();
    return $stmt->get_result();
}

function obtenerObservaciones($conn, $id_tutor) {
    $stmt = $conn->prepare("SELECT o.*, u.nombre, u.apellido 
                           FROM OBSERVACION o
                           JOIN USUARIO u ON o.id_usuario = u.id_usuario
                           WHERE o.id_tutor = ? AND o.activo = TRUE 
                           ORDER BY o.fecha_creacion DESC");
    $stmt->bind_param("i", $id_tutor);
    $stmt->execute();
    return $stmt->get_result();
}

function obtenerMensajesEstudiante($conn, $id_usuario, $id_tutor) {
    $stmt = $conn->prepare("SELECT 'comunicado' as tipo, id_comunicado as id, titulo, mensaje as contenido, 
                           fecha_creacion, NULL as tipo_obs, TRUE as leido
                           FROM COMUNICADO 
                           WHERE id_tutor = ? AND activo = TRUE
                           UNION ALL
                           SELECT 'observacion' as tipo, id_observacion as id, titulo, observacion as contenido, 
                           fecha_creacion, tipo as tipo_obs, leido
                           FROM OBSERVACION 
                           WHERE id_usuario = ? AND activo = TRUE
                           ORDER BY fecha_creacion DESC");
    $stmt->bind_param("ii", $id_tutor, $id_usuario);
    $stmt->execute();
    return $stmt->get_result();
}

function contarMensajesNoLeidos($conn, $id_usuario) {
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM OBSERVACION 
                           WHERE id_usuario = ? AND leido = FALSE AND activo = TRUE");
    $stmt->bind_param("i", $id_usuario);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc()['total'];
}

function marcarObservacionLeida($conn, $id_observacion) {
    $stmt = $conn->prepare("UPDATE OBSERVACION SET leido = TRUE WHERE id_observacion = ?");
    $stmt->bind_param("i", $id_observacion);
    return $stmt->execute();
}

// ============================================
// FUNCIONES DE JUEGOS Y CALIFICACIONES
// ============================================

function guardarCalificacionJuego($conn, $id_usuario, $juego_nombre, $puntuacion, $completado = false) {
    // Buscar o crear el juego
    $stmt = $conn->prepare("SELECT id_juego FROM JUEGO_INTERACTIVO WHERE nombre_juego = ?");
    $stmt->bind_param("s", $juego_nombre);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows == 0) {
        // Crear juego si no existe
        $stmt = $conn->prepare("INSERT INTO JUEGO_INTERACTIVO (nombre_juego, categoria, nivel_dificultad, activo) VALUES (?, 'Educativo', 'Medio', TRUE)");
        $stmt->bind_param("s", $juego_nombre);
        $stmt->execute();
        $id_juego = $conn->insert_id;
    } else {
        $id_juego = $result->fetch_assoc()['id_juego'];
    }
    
    // Guardar calificación
    $stmt = $conn->prepare("INSERT INTO CALIFICACION_JUEGO (id_usuario, id_juego, puntuacion, completado, fecha_juego) VALUES (?, ?, ?, ?, NOW())");
    $stmt->bind_param("iiii", $id_usuario, $id_juego, $puntuacion, $completado);
    return $stmt->execute();
}

function obtenerMejorPuntuacion($conn, $id_usuario, $juego_nombre) {
    $stmt = $conn->prepare("SELECT MAX(cj.puntuacion) as mejor_puntuacion, COUNT(*) as veces_jugado
                           FROM CALIFICACION_JUEGO cj
                           JOIN JUEGO_INTERACTIVO j ON cj.id_juego = j.id_juego
                           WHERE cj.id_usuario = ? AND j.nombre_juego = ?");
    $stmt->bind_param("is", $id_usuario, $juego_nombre);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    return $result ?: ['mejor_puntuacion' => 0, 'veces_jugado' => 0];
}

// ============================================
// FUNCIÓN PARA INICIALIZAR MATERIALES TEA
// ============================================

function inicializarMaterialesTEA($conn) {
    // Verificar si ya existen materiales
    $check = $conn->query("SELECT COUNT(*) as total FROM MATERIAL WHERE tipo = 'TEA Adaptado'");
    if ($check->fetch_assoc()['total'] > 0) {
        return; // Ya hay materiales inicializados
    }
    
    // Materiales para 1° Grado - Nivel Básico Inicial
    $materiales_1 = [
        [
            'titulo' => 'Reconocimiento de Vocales con Apoyo Visual',
            'descripcion' => 'Actividades visuales y táctiles para aprender las vocales. Incluye imágenes claras, sonidos y asociaciones.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Básico',
            'duracion' => '15 min',
            'grado' => '1°',
            'materia' => 'Español',
            'contenido' => 'Uso de pictogramas para cada vocal. Ejercicios de trazo guiado. Asociación vocal-imagen-sonido. Repetición estructurada.'
        ],
        [
            'titulo' => 'Números del 1 al 10 con Objetos Concretos',
            'descripcion' => 'Aprendizaje de números mediante manipulación de objetos y conteo visual paso a paso.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Básico',
            'duracion' => '20 min',
            'grado' => '1°',
            'materia' => 'Matemáticas',
            'contenido' => 'Conteo con bloques y fichas. Asociación número-cantidad. Ejercicios visuales con colores. Rutinas de conteo estructuradas.'
        ],
        [
            'titulo' => 'Colores y Formas Básicas con Categorización',
            'descripcion' => 'Identificación de colores primarios y formas geométricas básicas mediante clasificación visual.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Básico',
            'duracion' => '15 min',
            'grado' => '1°',
            'materia' => 'Ciencias Naturales',
            'contenido' => 'Identificación de 5 colores básicos. Clasificación por color y forma. Ejercicios de apareamiento. Uso de apoyos visuales claros.'
        ]
    ];
    
    // Materiales para 2° Grado - Nivel Básico Avanzado
    $materiales_2 = [
        [
            'titulo' => 'Sílabas Simples con Secuencias Visuales',
            'descripcion' => 'Construcción de palabras con sílabas simples usando apoyos visuales y auditivos estructurados.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Básico-Intermedio',
            'duracion' => '20 min',
            'grado' => '2°',
            'materia' => 'Español',
            'contenido' => 'Formación de sílabas MA-ME-MI-MO-MU. Construcción de palabras simples. Uso de tarjetas visuales. Lectura con apoyo pictográfico.'
        ],
        [
            'titulo' => 'Sumas y Restas hasta el 20 con Material Visual',
            'descripcion' => 'Operaciones básicas con números hasta 20 usando líneas numéricas y objetos manipulables.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Básico-Intermedio',
            'duracion' => '25 min',
            'grado' => '2°',
            'materia' => 'Matemáticas',
            'contenido' => 'Línea numérica visual del 0 al 20. Sumas con objetos concretos. Restas sin prestamos. Ejercicios paso a paso con verificación.'
        ],
        [
            'titulo' => 'Animales y sus Características con Organizadores',
            'descripcion' => 'Clasificación de animales usando organizadores gráficos y características observables.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Básico-Intermedio',
            'duracion' => '20 min',
            'grado' => '2°',
            'materia' => 'Ciencias Naturales',
            'contenido' => 'Clasificación: mamíferos, aves, peces. Características físicas observables. Uso de tablas visuales. Asociación imagen-texto.'
        ]
    ];
    
    // Materiales para 3° Grado - Nivel Intermedio
    $materiales_3 = [
        [
            'titulo' => 'Comprensión Lectora con Textos Estructurados',
            'descripcion' => 'Lectura de textos cortos con estructura predecible y preguntas guiadas paso a paso.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Intermedio',
            'duracion' => '25 min',
            'grado' => '3°',
            'materia' => 'Español',
            'contenido' => 'Textos de 5-8 oraciones. Estructura inicio-desarrollo-fin clara. Preguntas literales con apoyo visual. Organizadores gráficos para comprensión.'
        ],
        [
            'titulo' => 'Multiplicación con Patrones Visuales',
            'descripcion' => 'Introducción a la multiplicación usando arreglos rectangulares y patrones repetitivos.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Intermedio',
            'duracion' => '30 min',
            'grado' => '3°',
            'materia' => 'Matemáticas',
            'contenido' => 'Tablas del 2, 5 y 10 con patrones. Arreglos visuales en cuadrícula. Suma repetida como multiplicación. Ejercicios con estructura fija.'
        ],
        [
            'titulo' => 'Estados de la Materia con Experimentos Visuales',
            'descripcion' => 'Exploración de sólidos, líquidos y gases mediante observación directa y secuencias fotográficas.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Intermedio',
            'duracion' => '30 min',
            'grado' => '3°',
            'materia' => 'Ciencias Naturales',
            'contenido' => 'Identificación de estados con ejemplos cotidianos. Secuencias visuales de cambios de estado. Experimentos simples con predicción. Tabla comparativa de características.'
        ]
    ];
    
    // Materiales para 4° Grado - Nivel Intermedio Avanzado
    $materiales_4 = [
        [
            'titulo' => 'Tipos de Texto con Mapas Conceptuales',
            'descripcion' => 'Identificación de narrativo, descriptivo e informativo usando organizadores visuales y ejemplos claros.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Intermedio-Avanzado',
            'duracion' => '30 min',
            'grado' => '4°',
            'materia' => 'Español',
            'contenido' => 'Características distintivas de cada tipo. Ejemplos con código de colores. Mapas conceptuales de estructura. Ejercicios de identificación guiados.'
        ],
        [
            'titulo' => 'Fracciones Básicas con Representación Visual',
            'descripcion' => 'Concepto de fracciones simples usando círculos, rectángulos y situaciones concretas.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Intermedio-Avanzado',
            'duracion' => '35 min',
            'grado' => '4°',
            'materia' => 'Matemáticas',
            'contenido' => 'Fracciones 1/2, 1/4, 1/3 con figuras. Equivalencias visuales. Problemas con dibujos de apoyo. Secuencia de pasos para resolver.'
        ],
        [
            'titulo' => 'Ecosistemas con Diagramas de Flujo',
            'descripcion' => 'Estudio de ecosistemas usando diagramas de flujo y relaciones causa-efecto visualizadas.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Intermedio-Avanzado',
            'duracion' => '30 min',
            'grado' => '4°',
            'materia' => 'Ciencias Naturales',
            'contenido' => 'Componentes del ecosistema con imágenes. Cadenas alimenticias visuales. Relaciones con flechas de dirección. Ejemplos de ecosistemas locales.'
        ]
    ];
    
    // Materiales para 5° Grado - Nivel Avanzado
    $materiales_5 = [
        [
            'titulo' => 'Análisis de Textos con Guías Estructuradas',
            'descripcion' => 'Análisis literario básico usando guías de lectura y preguntas de nivel creciente.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Avanzado',
            'duracion' => '35 min',
            'grado' => '5°',
            'materia' => 'Español',
            'contenido' => 'Identificación de personajes con tabla. Secuencia de eventos con línea de tiempo. Causa y efecto con diagrama. Predicciones con evidencia textual.'
        ],
        [
            'titulo' => 'Decimales y Porcentajes con Modelos Visuales',
            'descripcion' => 'Comprensión de decimales y porcentajes usando cuadrículas de 100 y situaciones cotidianas.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Avanzado',
            'duracion' => '40 min',
            'grado' => '5°',
            'materia' => 'Matemáticas',
            'contenido' => 'Decimales con cuadrícula de centésimas. Equivalencia decimal-fracción-porcentaje. Problemas del mundo real con pasos claros. Tabla de conversiones.'
        ],
        [
            'titulo' => 'Sistema Solar con Modelos a Escala',
            'descripcion' => 'Estudio del sistema solar usando modelos visuales, comparaciones y datos organizados en tablas.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Avanzado',
            'duracion' => '35 min',
            'grado' => '5°',
            'materia' => 'Ciencias Naturales',
            'contenido' => 'Planetas con características en tabla. Comparación de tamaños con objetos familiares. Órbitas con diagrama. Datos científicos simplificados.'
        ]
    ];
    
    // Materiales para 6° Grado - Nivel Avanzado Superior
    $materiales_6 = [
        [
            'titulo' => 'Redacción de Ensayos con Plantillas Visuales',
            'descripcion' => 'Escritura de ensayos simples usando plantillas estructuradas y organizadores de ideas.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Avanzado-Superior',
            'duracion' => '40 min',
            'grado' => '6°',
            'materia' => 'Español',
            'contenido' => 'Estructura de ensayo con colores (introducción-desarrollo-conclusión). Lista de verificación de elementos. Banco de conectores. Revisión paso a paso.'
        ],
        [
            'titulo' => 'Álgebra Inicial con Patrones y Secuencias',
            'descripcion' => 'Introducción al pensamiento algebraico usando patrones visuales y ecuaciones simples.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Avanzado-Superior',
            'duracion' => '40 min',
            'grado' => '6°',
            'materia' => 'Matemáticas',
            'contenido' => 'Secuencias numéricas con patrón visual. Ecuaciones simples con balanza. Variable como número desconocido. Pasos explícitos para resolver.'
        ],
        [
            'titulo' => 'Cuerpo Humano con Diagramas Interactivos',
            'descripcion' => 'Sistemas del cuerpo humano usando diagramas etiquetados y funciones en listas ordenadas.',
            'tipo' => 'TEA Adaptado',
            'nivel' => 'Avanzado-Superior',
            'duracion' => '40 min',
            'grado' => '6°',
            'materia' => 'Ciencias Naturales',
            'contenido' => 'Sistemas principales con diagramas claros. Funciones en puntos numerados. Relación entre sistemas con flechas. Vocabulario técnico con definiciones.'
        ]
    ];
    
    // Insertar materiales en la base de datos
    $todos_materiales = array_merge($materiales_1, $materiales_2, $materiales_3, $materiales_4, $materiales_5, $materiales_6);
    
    $stmt = $conn->prepare("INSERT INTO MATERIAL (id_materia, titulo, descripcion, tipo, nivel, duracion, grado_objetivo, contenido_tea, activo) 
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, TRUE)");
    
    foreach ($todos_materiales as $mat) {
        // Obtener id_materia
        $materia_query = $conn->query("SELECT id_materia FROM MATERIA WHERE nombre_materia = '{$mat['materia']}'");
        $id_materia = $materia_query->fetch_assoc()['id_materia'];
        
        $stmt->bind_param("isssssss", 
            $id_materia,
            $mat['titulo'],
            $mat['descripcion'],
            $mat['tipo'],
            $mat['nivel'],
            $mat['duracion'],
            $mat['grado'],
            $mat['contenido']
        );
        $stmt->execute();
    }
}

// ============================================
// PROCESAR AUTENTICACIÓN Y ACCIONES
// ============================================

$error_login = '';
$error_registro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
   
    // PROCESO DE LOGIN TUTOR
    if (isset($_POST['login_tutor'])) {
        $email = trim($_POST['email']);
        $password = $_POST['password'];
       
        if (!validarEmail($email)) {
            $error_login = "El correo debe ser @cbtis258.edu.mx";
        } else {
            $stmt = $conn->prepare("SELECT * FROM TUTOR WHERE email = ? AND activo = TRUE");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
           
            if ($result->num_rows > 0) {
                $tutor = $result->fetch_assoc();
                if (password_verify($password, $tutor['password'])) {
                    $_SESSION['tipo_usuario'] = 'tutor';
                    $_SESSION['tutor_id'] = $tutor['id_tutor'];
                    $_SESSION['tutor_nombre'] = $tutor['nombre'] . ' ' . $tutor['apellido'];
                    $_SESSION['tutor_email'] = $tutor['email'];
                    
                    // Inicializar materiales TEA si es necesario
                    inicializarMaterialesTEA($conn);
                    
                    header("Location: ?vista=home");
                    exit;
                } else {
                    $error_login = "Contraseña incorrecta";
                }
            } else {
                $error_login = "Usuario no encontrado";
            }
        }
    }
    
    // PROCESO DE RECUPERACIÓN DE CONTRASEÑA
    if (isset($_POST['recuperar_password'])) {
        $email = trim($_POST['email_recuperar']);
        $telefono = trim($_POST['telefono_recuperar']);
        
        if (!validarEmail($email)) {
            $error_login = "El correo debe ser @cbtis258.edu.mx";
        } elseif (!validarTelefono($telefono)) {
            $error_login = "El teléfono debe tener exactamente 10 dígitos";
        } else {
            $stmt = $conn->prepare("SELECT * FROM TUTOR WHERE email = ? AND telefono = ? AND activo = TRUE");
            $stmt->bind_param("ss", $email, $telefono);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $_SESSION['recuperar_id'] = $result->fetch_assoc()['id_tutor'];
                header("Location: ?modo=tutor&recuperar=cambiar");
                exit;
            } else {
                $error_login = "Los datos no coinciden con ningún tutor registrado";
            }
        }
    }
    
    // PROCESO DE CAMBIO DE CONTRASEÑA
    if (isset($_POST['cambiar_password'])) {
        $nueva_password = $_POST['nueva_password'];
        $confirmar_password = $_POST['confirmar_password'];
        $id_tutor = $_SESSION['recuperar_id'];
        
        if (!validarPassword($nueva_password)) {
            $error_login = "La contraseña debe tener mínimo 8 caracteres, incluir mayúsculas, minúsculas y números";
        } elseif ($nueva_password !== $confirmar_password) {
            $error_login = "Las contraseñas no coinciden";
        } else {
            $password_hash = password_hash($nueva_password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE TUTOR SET password = ? WHERE id_tutor = ?");
            $stmt->bind_param("si", $password_hash, $id_tutor);
            
            if ($stmt->execute()) {
                unset($_SESSION['recuperar_id']);
                header("Location: ?modo=tutor&exito=1");
                exit;
            } else {
                $error_login = "Error al cambiar la contraseña";
            }
        }
    }
    
    // PROCESO DE LOGIN ESTUDIANTE
    if (isset($_POST['login_estudiante'])) {
        $username = trim($_POST['username']);
        $password = $_POST['password'];
        
        $stmt = $conn->prepare("SELECT * FROM USUARIO WHERE CONCAT(LOWER(nombre), LOWER(apellido)) = LOWER(?) AND activo = TRUE");
        $username_concat = str_replace(' ', '', $username);
        $stmt->bind_param("s", $username_concat);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $estudiante= $result->fetch_assoc();
            $password_esperado = str_replace('-', '', $estudiante['fecha_nacimiento']);
            
            if ($password === $password_esperado) {
                $_SESSION['tipo_usuario'] = 'estudiante';
                $_SESSION['estudiante_id'] = $estudiante['id_usuario'];
                $_SESSION['estudiante_nombre'] = $estudiante['nombre'] . ' ' . $estudiante['apellido'];
                $_SESSION['estudiante_tutor_id'] = $estudiante['id_tutor'];
                $_SESSION['estudiante_grado'] = $estudiante['grado_escolar'];
                header("Location: ?vista=estudiante_home");
                exit;
            } else {
                $error_login = "Contraseña incorrecta";
            }
        } else {
            $error_login = "Estudiante no encontrado";
        }
    }
   
    // PROCESO DE REGISTRO TUTOR
    if (isset($_POST['registro'])) {
        $nombre = trim($_POST['reg_nombre']);
        $apellido = trim($_POST['reg_apellido']);
        $email = trim($_POST['reg_email']);
        $telefono = trim($_POST['reg_telefono']);
        $password = $_POST['reg_password'];
        $password_confirm = $_POST['reg_password_confirm'];
       
        if (!validarNombre($nombre)) {
            $error_registro = "El nombre solo debe contener letras (mínimo 2 caracteres)";
        } elseif (!validarNombre($apellido)) {
            $error_registro = "El apellido solo debe contener letras (mínimo 2 caracteres)";
        } elseif (!validarEmail($email)) {
            $error_registro = "El correo debe ser institucional: @cbtis258.edu.mx";
        } elseif (!validarTelefono($telefono)) {
            $error_registro = "El teléfono debe tener exactamente 10 dígitos";
        } elseif (!validarPassword($password)) {
            $error_registro = "La contraseña debe tener mínimo 8 caracteres, incluir mayúsculas, minúsculas y números";
        } elseif ($password !== $password_confirm) {
            $error_registro = "Las contraseñas no coinciden";
        } else {
            $stmt = $conn->prepare("SELECT id_tutor FROM TUTOR WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                $error_registro = "Este correo ya está registrado";
            } else {
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO TUTOR (nombre, apellido, email, telefono, password, relacion, activo) VALUES (?, ?, ?, ?, ?, 'Tutor', TRUE)");
                $stmt->bind_param("sssss", $nombre, $apellido, $email, $telefono, $password_hash);
               
                if ($stmt->execute()) {
                    $_SESSION['tipo_usuario'] = 'tutor';
                    $_SESSION['tutor_id'] = $conn->insert_id;
                    $_SESSION['tutor_nombre'] = $nombre . ' ' . $apellido;
                    $_SESSION['tutor_email'] = $email;
                    
                    // Inicializar materiales TEA
                    inicializarMaterialesTEA($conn);
                    
                    header("Location: ?vista=home");
                    exit;
                } else {
                    $error_registro = "Error al registrar usuario";
                }
            }
        }
    }
   
    // GUARDAR CALIFICACIÓN DE JUEGO
    if (isset($_POST['guardar_juego']) && isset($_SESSION['estudiante_id'])) {
        $juego = $_POST['juego_nombre'];
        $puntuacion = intval($_POST['puntuacion']);
        $completado = isset($_POST['completado']) ? 1 : 0;
        
        guardarCalificacionJuego($conn, $_SESSION['estudiante_id'], $juego, $puntuacion, $completado);
        $_SESSION['mensaje_juego'] = "¡Puntuación guardada! 🎉";
    }
    
    // PROCESO DE LOGOUT
    if (isset($_POST['logout'])) {
        session_destroy();
        header("Location: index.php");
        exit;
    }
    
    // MARCAR OBSERVACIÓN COMO LEÍDA
    if (isset($_POST['marcar_leido'])) {
        $id_obs = $_POST['id_observacion'];
        marcarObservacionLeida($conn, $id_obs);
        header("Location: ?vista=estudiante_mensajes");
        exit;
    }
    
    // GESTIÓN DE USUARIOS (TUTOR)
    if (isset($_POST['guardar_usuario'])) {
        $id = $_POST['id_usuario'] ?? null;
        $nombre = $_POST['nombre'];
        $apellido = $_POST['apellido'];
        $edad = $_POST['edad'];
        $grado = $_POST['grado_escolar'];
        $fecha_nac = $_POST['fecha_nacimiento'];
        $id_tutor = $_SESSION['tutor_id'];
       
        if ($id) {
            $stmt = $conn->prepare("SELECT id_tutor FROM USUARIO WHERE id_usuario = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result()->fetch_assoc();
            
            if ($result['id_tutor'] != $_SESSION['tutor_id']) {
                $mensaje = "No tienes permiso para editar este estudiante";
            } else {
                $sql = "UPDATE USUARIO SET nombre = ?, apellido = ?, fecha_nacimiento = ?, edad = ?, grado_escolar = ? WHERE id_usuario = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("sssisi", $nombre, $apellido, $fecha_nac, $edad, $grado, $id);
                $stmt->execute();
                $mensaje = "Estudiante actualizado correctamente ✅";
            }
        } else {
            $sql = "INSERT INTO USUARIO (nombre, apellido, fecha_nacimiento, edad, grado_escolar, id_tutor) VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssisi", $nombre, $apellido, $fecha_nac, $edad, $grado, $id_tutor);
            $stmt->execute();
            $mensaje = "Estudiante creado correctamente ✅";
        }
    }
   
    if (isset($_POST['eliminar_usuario'])) {
        $id = $_POST['id_usuario'];
        $stmt = $conn->prepare("SELECT id_tutor FROM USUARIO WHERE id_usuario = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        
        if ($result['id_tutor'] != $_SESSION['tutor_id']) {
            $mensaje = "No tienes permiso para eliminar este estudiante";
        } else {
            $sql = "UPDATE USUARIO SET activo = FALSE WHERE id_usuario = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $mensaje = "Estudiante eliminado correctamente ✅";
        }
    }
    
    // GESTIÓN DE COMUNICADOS
    if (isset($_POST['guardar_comunicado'])) {
        $titulo = trim($_POST['titulo_comunicado']);
        $mensaje_com = trim($_POST['mensaje_comunicado']);
        $id_tutor = $_SESSION['tutor_id'];
        
        $stmt = $conn->prepare("INSERT INTO COMUNICADO (id_tutor, titulo, mensaje) VALUES (?, ?, ?)");
        $stmt->bind_param("iss", $id_tutor, $titulo, $mensaje_com);
        
        if ($stmt->execute()) {
            $mensaje = "Comunicado publicado correctamente ✅";
        } else {
            $mensaje = "Error al publicar el comunicado";
        }
    }
    
    if (isset($_POST['eliminar_comunicado'])) {
        $id_comunicado = $_POST['id_comunicado'];
        $stmt = $conn->prepare("UPDATE COMUNICADO SET activo = FALSE WHERE id_comunicado = ? AND id_tutor = ?");
        $stmt->bind_param("ii", $id_comunicado, $_SESSION['tutor_id']);
        $stmt->execute();
        $mensaje = "Comunicado eliminado correctamente ✅";
    }
    
    // GESTIÓN DE OBSERVACIONES
    if (isset($_POST['guardar_observacion'])) {
        $id_usuario = $_POST['id_usuario_obs'];
        $titulo = trim($_POST['titulo_observacion']);
        $observacion = trim($_POST['texto_observacion']);
        $tipo = $_POST['tipo_observacion'];
        $id_tutor = $_SESSION['tutor_id'];
        
        $stmt = $conn->prepare("SELECT id_tutor FROM USUARIO WHERE id_usuario = ?");
        $stmt->bind_param("i", $id_usuario);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        
        if ($result['id_tutor'] != $_SESSION['tutor_id']) {
            $mensaje = "No tienes permiso para agregar observaciones a este estudiante";
        } else {
            $stmt = $conn->prepare("INSERT INTO OBSERVACION (id_usuario, id_tutor, titulo, observacion, tipo) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("iisss", $id_usuario, $id_tutor, $titulo, $observacion, $tipo);
            
            if ($stmt->execute()) {
                $mensaje = "Observación guardada correctamente ✅";
            } else {
                $mensaje = "Error al guardar la observación";
            }
        }
    }
    
    if (isset($_POST['eliminar_observacion'])) {
        $id_observacion = $_POST['id_observacion'];
        $stmt = $conn->prepare("UPDATE OBSERVACION SET activo = FALSE WHERE id_observacion = ? AND id_tutor = ?");
        $stmt->bind_param("ii", $id_observacion, $_SESSION['tutor_id']);
        $stmt->execute();
        $mensaje = "Observación eliminada correctamente ✅";
    }
}

// ============================================
// VERIFICAR SI ESTÁ LOGUEADO Y TIPO DE USUARIO
// ============================================

$logueado = isset($_SESSION['tipo_usuario']);
$es_tutor = isset($_SESSION['tipo_usuario']) && $_SESSION['tipo_usuario'] === 'tutor';
$es_estudiante = isset($_SESSION['tipo_usuario']) && $_SESSION['tipo_usuario'] === 'estudiante';

// ============================================
// PANTALLA DE LOGIN
// ============================================

if (!$logueado) {
    $modo_login = $_GET['modo'] ?? 'tutor';
    $recuperar = $_GET['recuperar'] ?? null;
    $exito = $_GET['exito'] ?? null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Plataforma TEA</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        .bg-pattern {
            background-color: #667eea;
            background-image: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.1'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
        }
        .password-strength { height: 4px; transition: all 0.3s; }
        .tab-button.active { background-color: white; color: #667eea; }
    </style>
</head>
<body class="bg-pattern min-h-screen flex items-center justify-center p-4">
    <div class="max-w-6xl w-full">
        <div class="bg-white rounded-t-2xl p-4 flex justify-center gap-4 shadow-lg">
            <a href="?modo=tutor" class="tab-button <?= $modo_login === 'tutor' ? 'active' : 'bg-purple-100' ?> px-8 py-3 rounded-lg font-bold text-lg transition">
                👨‍🏫 Tutor
            </a>
            <a href="?modo=estudiante" class="tab-button <?= $modo_login === 'estudiante' ? 'active' : 'bg-purple-100' ?> px-8 py-3 rounded-lg font-bold text-lg transition">
                🎓 Estudiante
            </a>
        </div>
        
        <div class="bg-white rounded-b-2xl shadow-2xl overflow-hidden">
            <div class="flex flex-col md:flex-row">
                
                <?php if ($modo_login === 'tutor'): ?>
                <div class="w-full md:w-1/2 p-8 md:p-12">
                    <div class="mb-8">
                        <h1 class="text-4xl font-bold text-gray-800 mb-2">Bienvenido Tutor 👋</h1>
                        <p class="text-gray-600">Plataforma Educativa TEA - CBTIS 258</p>
                    </div>
                   
                    <?php if ($exito): ?>
                        <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded">
                            <p class="font-medium">✅ Contraseña cambiada exitosamente. Ahora puedes iniciar sesión</p>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($error_login): ?>
                        <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded">
                            <p class="font-medium">⚠️ <?= htmlspecialchars($error_login) ?></p>
                        </div>
                    <?php endif; ?>
                   
                    <?php if ($recuperar === 'solicitar'): ?>
                    <form method="POST" class="space-y-6">
                        <div class="bg-blue-50 border-l-4 border-blue-500 p-4 rounded">
                            <p class="text-sm text-blue-700">🔓 Ingresa tu correo y teléfono registrados para recuperar tu contraseña</p>
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Correo Institucional</label>
                            <input type="email" name="email_recuperar" required
                                   placeholder="ejemplo@cbtis258.edu.mx"
                                   pattern="[a-zA-Z0-9._-]+@cbtis258\.edu\.mx"
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500">
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Teléfono (10 dígitos)</label>
                            <input type="tel" name="telefono_recuperar" required
                                   pattern="[0-9]{10}" maxlength="10"
                                   placeholder="8123456789"
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500">
                        </div>
                        
                        <button type="submit" name="recuperar_password"
                                class="w-full bg-gradient-to-r from-purple-600 to-pink-600 text-white py-3 rounded-lg font-medium hover:from-purple-700 hover:to-pink-700 transition transform hover:scale-105">
                            🔓 Recuperar Contraseña
                        </button>
                        
                        <a href="?modo=tutor" class="block text-center text-purple-600 hover:underline">
                            ← Volver al inicio de sesión
                        </a>
                    </form>
                    
                    <?php elseif ($recuperar === 'cambiar'): ?>
                    <form method="POST" class="space-y-6">
                        <div class="bg-green-50 border-l-4 border-green-500 p-4 rounded">
                            <p class="text-sm text-green-700">✅ Verificación exitosa. Ingresa tu nueva contraseña</p>
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Nueva Contraseña</label>
                            <input type="password" name="nueva_password" id="nueva_password" required minlength="8"
                                   onkeyup="checkPasswordStrength(this.value)"
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500">
                            <div id="password-strength" class="password-strength mt-2 rounded-full"></div>
                            <p class="text-xs text-gray-500 mt-1">Mínimo 8 caracteres, mayúsculas, minúsculas y números</p>
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Confirmar Nueva Contraseña</label>
                            <input type="password" name="confirmar_password" required minlength="8"
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500">
                        </div>
                        
                        <button type="submit" name="cambiar_password"
                                class="w-full bg-gradient-to-r from-green-600 to-blue-600 text-white py-3 rounded-lg font-medium hover:from-green-700 hover:to-blue-700 transition transform hover:scale-105">
                            💾 Guardar Nueva Contraseña
                        </button>
                    </form>
                    
                    <?php else: ?>
                    <form method="POST" class="space-y-6">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Correo Institucional</label>
                            <input type="email" name="email" required
                                   placeholder="ejemplo@cbtis258.edu.mx"
                                   pattern="[a-zA-Z0-9._-]+@cbtis258\.edu\.mx"
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500">
                            <p class="text-xs text-gray-500 mt-1">Debe terminar en @cbtis258.edu.mx</p>
                        </div>
                       
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Contraseña</label>
                            <input type="password" name="password" required minlength="8"
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500">
                        </div>
                       
                        <button type="submit" name="login_tutor"
                                class="w-full bg-gradient-to-r from-purple-600 to-pink-600 text-white py-3 rounded-lg font-medium hover:from-purple-700 hover:to-pink-700 transition transform hover:scale-105">
                            Iniciar Sesión 🚀
                        </button>
                        
                        <a href="?modo=tutor&recuperar=solicitar" class="block text-center text-purple-600 hover:underline text-sm">
                            ¿Olvidaste tu contraseña? 🔒
                        </a>
                    </form>
                    <?php endif; ?>
                </div>
               
                <div class="w-full md:w-1/2 bg-gradient-to-br from-purple-600 to-pink-600 p-8 md:p-12 text-white">
                    <div class="mb-8">
                        <h2 class="text-3xl font-bold mb-2">Crear Cuenta 📝</h2>
                        <p class="opacity-90">Regístrate para acceder a la plataforma</p>
                    </div>
                   
                    <?php if ($error_registro): ?>
                        <div class="bg-red-500 bg-opacity-20 border-l-4 border-white p-4 mb-6 rounded">
                            <p class="font-medium">⚠️ <?= htmlspecialchars($error_registro) ?></p>
                        </div>
                    <?php endif; ?>
                   
                    <form method="POST" class="space-y-4">
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium mb-2">Nombre</label>
                                <input type="text" name="reg_nombre" required pattern="[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]{2,}"
                                       class="w-full px-4 py-2 rounded-lg bg-white bg-opacity-20 border border-white border-opacity-30 text-white placeholder-white placeholder-opacity-70">
                            </div>
                            <div>
                                <label class="block text-sm font-medium mb-2">Apellido</label>
                                <input type="text" name="reg_apellido" required pattern="[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]{2,}"
                                       class="w-full px-4 py-2 rounded-lg bg-white bg-opacity-20 border border-white border-opacity-30 text-white placeholder-white placeholder-opacity-70">
                            </div>
                        </div>
                       
                        <div>
                            <label class="block text-sm font-medium mb-2">Correo Institucional</label>
                            <input type="email" name="reg_email" required
                                   pattern="[a-zA-Z0-9._-]+@cbtis258\.edu\.mx"
                                   placeholder="ejemplo@cbtis258.edu.mx"
                                   class="w-full px-4 py-2 rounded-lg bg-white bg-opacity-20 border border-white border-opacity-30 text-white placeholder-white placeholder-opacity-70">
                        </div>
                       
                        <div>
                            <label class="block text-sm font-medium mb-2">Teléfono (10 dígitos)</label>
                            <input type="tel" name="reg_telefono" required pattern="[0-9]{10}"
                                   placeholder="8123456789" maxlength="10"
                                   class="w-full px-4 py-2 rounded-lg bg-white bg-opacity-20 border border-white border-opacity-30 text-white placeholder-white placeholder-opacity-70">
                        </div>
                       
                        <div>
                            <label class="block text-sm font-medium mb-2">Contraseña</label>
                            <input type="password" name="reg_password" id="reg_password" required minlength="8"
                                   onkeyup="checkPasswordStrength(this.value)"
                                   class="w-full px-4 py-2 rounded-lg bg-white bg-opacity-20 border border-white border-opacity-30 text-white placeholder-white placeholder-opacity-70">
                            <div id="password-strength" class="password-strength mt-2 rounded-full"></div>
                            <p class="text-xs mt-1 opacity-75">Mínimo 8 caracteres, mayúsculas, minúsculas y números</p>
                        </div>
                       
                        <div>
                            <label class="block text-sm font-medium mb-2">Confirmar Contraseña</label>
                            <input type="password" name="reg_password_confirm" required minlength="8"
                                   class="w-full px-4 py-2 rounded-lg bg-white bg-opacity-20 border border-white border-opacity-30 text-white placeholder-white placeholder-opacity-70">
                        </div>
                       
                        <button type="submit" name="registro"
                                class="w-full bg-white text-purple-600 py-3 rounded-lg font-bold hover:bg-gray-100 transition transform hover:scale-105">
                            Registrarse ✨
                        </button>
                    </form>
                </div>
                
                <?php else: ?>
                <div class="w-full p-8 md:p-12">
                    <div class="mb-8 text-center">
                        <div class="text-6xl mb-4">🎓</div>
                        <h1 class="text-4xl font-bold text-gray-800 mb-2">¡Hola Estudiante!</h1>
                        <p class="text-gray-600">Accede a tus materiales y juegos educativos</p>
                    </div>
                   
                    <?php if ($error_login): ?>
                        <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded">
                            <p class="font-medium">⚠️ <?= htmlspecialchars($error_login) ?></p>
                        </div>
                    <?php endif; ?>
                   
                    <form method="POST" class="space-y-6 max-w-md mx-auto">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Usuario</label>
                            <input type="text" name="username" required
                                   placeholder="Tu nombre y apellido (sin espacios)"
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                            <p class="text-xs text-gray-500 mt-1">Ejemplo: JuanPerez</p>
                        </div>
                       
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Contraseña</label>
                            <input type="password" name="password" required
                                   placeholder="Tu fecha de nacimiento (AAAAMMDD)"
                                   class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                            <p class="text-xs text-gray-500 mt-1">Ejemplo: 20150315 (para 15 de marzo de 2015)</p>
                        </div>
                       
                        <button type="submit" name="login_estudiante"
                                class="w-full bg-gradient-to-r from-blue-600 to-green-600 text-white py-3 rounded-lg font-medium hover:from-blue-700 hover:to-green-700 transition transform hover:scale-105">
                            Entrar a Aprender 🚀
                        </button>
                    </form>
                    
                    <div class="mt-8 p-4 bg-blue-50 rounded-lg max-w-md mx-auto">
                        <p class="text-sm text-gray-700">
                            <strong>💡 Ayuda:</strong> Si no puedes entrar, pídele a tu tutor que te ayude con tus datos de acceso.
                        </p>
                    </div>
                </div>
                <?php endif; ?>
                
            </div>
        </div>
    </div>
   
    <script>
        function checkPasswordStrength(password) {
            const strengthBar = document.getElementById('password-strength');
            if (!strengthBar) return;
            
            let strength = 0;
           
            if (password.length >= 8) strength++;
            if (password.match(/[a-z]/)) strength++;
            if (password.match(/[A-Z]/)) strength++;
            if (password.match(/[0-9]/)) strength++;
           
            const colors = ['bg-red-500', 'bg-orange-500', 'bg-yellow-500', 'bg-green-500'];
            const widths = ['25%', '50%', '75%', '100%'];
           
            if (strength > 0) {
                strengthBar.className = 'password-strength mt-2 rounded-full ' + colors[strength - 1];
                strengthBar.style.width = widths[strength - 1];
            }
        }
       
        const telefonoInputs = document.querySelectorAll('input[name="reg_telefono"], input[name="telefono_recuperar"]');
        telefonoInputs.forEach(input => {
            input.addEventListener('input', function(e) {
                this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);
            });
        });
        
        const nombreInputs = document.querySelectorAll('input[name="reg_nombre"], input[name="reg_apellido"]');
        nombreInputs.forEach(input => {
            input.addEventListener('input', function(e) {
                this.value = this.value.replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s]/g, '');
            });
        });
    </script>
</body>
</html>
<?php
    exit;
}

// ============================================
// PANEL DE ESTUDIANTE - CON JUEGOS Y MATERIALES TEA INTEGRADOS
// ============================================

if ($es_estudiante) {
    $estudiante_info = obtenerInfoEstudiante($conn, $_SESSION['estudiante_id']);
    $vista = $_GET['vista'] ?? 'estudiante_home';
    $juego = $_GET['juego'] ?? null;
    $material_id = $_GET['material'] ?? null;
    
    $materias = obtenerMaterias($conn);
    $mis_calificaciones = obtenerCalificacionesUsuario($conn, $_SESSION['estudiante_id']);
    $mis_juegos = obtenerCalificacionesJuego($conn, $_SESSION['estudiante_id']);
    $mis_mensajes = obtenerMensajesEstudiante($conn, $_SESSION['estudiante_id'], $_SESSION['estudiante_tutor_id']);
    $mensajes_no_leidos = contarMensajesNoLeidos($conn, $_SESSION['estudiante_id']);
    
    // VISTA DE MATERIAL TEA INDIVIDUAL
    if ($material_id && $vista == 'estudiante_ver_material') {
        $stmt = $conn->prepare("SELECT mat.*, m.nombre_materia, m.icono 
                               FROM MATERIAL mat 
                               JOIN MATERIA m ON mat.id_materia = m.id_materia 
                               WHERE mat.id_material = ? AND mat.activo = TRUE");
        $stmt->bind_param("i", $material_id);
        $stmt->execute();
        $material = $stmt->get_result()->fetch_assoc();
        
        if ($material):
        ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($material['titulo']) ?> - Plataforma TEA</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        .material-content { line-height: 2; font-size: 1.1rem; }
        .material-section { border-left: 4px solid #667eea; padding-left: 20px; margin-bottom: 30px; }
        .material-highlight { background-color: #fef3c7; padding: 3px 8px; border-radius: 4px; }
        .step-number { 
            display: inline-flex; 
            align-items: center; 
            justify-content: center;
            width: 35px; 
            height: 35px; 
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white; 
            border-radius: 50%; 
            font-weight: bold;
            margin-right: 12px;
        }
    </style>
</head>
<body class="bg-gradient-to-br from-blue-50 to-purple-50 min-h-screen p-6">
    <div class="max-w-4xl mx-auto">
        <div class="bg-white rounded-2xl shadow-2xl overflow-hidden">
            
            <!-- Header del Material -->
            <div class="bg-gradient-to-r from-blue-500 to-purple-600 p-8 text-white">
                <div class="flex justify-between items-start mb-4">
                    <div class="flex-1">
                        <div class="flex items-center gap-3 mb-3">
                            <span class="text-5xl"><?= $material['icono'] ?></span>
                            <div>
                                <p class="text-sm opacity-90 uppercase font-bold">📚 <?= htmlspecialchars($material['nombre_materia']) ?></p>
                                <h1 class="text-3xl font-bold"><?= htmlspecialchars($material['titulo']) ?></h1>
                            </div>
                        </div>
                    </div>
                    <a href="?vista=estudiante_materiales" class="bg-white bg-opacity-20 hover:bg-opacity-30 px-4 py-2 rounded-lg font-bold transition">
                        ← Volver
                    </a>
                </div>
                
                <div class="flex flex-wrap gap-3">
                    <span class="bg-white bg-opacity-20 px-3 py-1 rounded-full text-sm font-medium">
                        🎯 <?= $material['nivel'] ?>
                    </span>
                    <span class="bg-white bg-opacity-20 px-3 py-1 rounded-full text-sm font-medium">
                        ⏱️ <?= $material['duracion'] ?>
                    </span>
                    <span class="bg-white bg-opacity-20 px-3 py-1 rounded-full text-sm font-medium">
                        📖 Grado: <?= $material['grado_objetivo'] ?>
                    </span>
                    <span class="bg-green-400 bg-opacity-90 px-3 py-1 rounded-full text-sm font-bold">
                        ✨ Adaptado TEA
                    </span>
                </div>
            </div>
            
            <!-- Descripción -->
            <div class="p-8 bg-blue-50 border-b-4 border-blue-200">
                <h2 class="text-xl font-bold text-gray-800 mb-3 flex items-center gap-2">
                    <span class="text-2xl">💡</span> ¿Qué aprenderás?
                </h2>
                <p class="text-gray-700 text-lg leading-relaxed">
                    <?= htmlspecialchars($material['descripcion']) ?>
                </p>
            </div>
            
            <!-- Contenido Principal TEA -->
            <div class="p-8">
                <div class="material-content">
                    <?php
                    // Procesar el contenido TEA
                    $contenido_tea = $material['contenido_tea'];
                    $secciones = explode('.', $contenido_tea);
                    $contador = 1;
                    
                    echo '<div class="space-y-6">';
                    
                    foreach ($secciones as $seccion) {
                        $seccion = trim($seccion);
                        if (!empty($seccion)) {
                            echo '<div class="material-section bg-gray-50 p-6 rounded-xl">';
                            echo '<div class="flex items-start">';
                            echo '<span class="step-number">' . $contador . '</span>';
                            echo '<p class="text-gray-800 flex-1 pt-1">' . htmlspecialchars($seccion) . '.</p>';
                            echo '</div>';
                            echo '</div>';
                            $contador++;
                        }
                    }
                    
                    echo '</div>';
                    ?>
                </div>
                
                <!-- Consejos de Aprendizaje TEA -->
                <div class="mt-8 bg-gradient-to-r from-yellow-50 to-orange-50 border-l-4 border-yellow-400 p-6 rounded-xl">
                    <h3 class="text-xl font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <span class="text-2xl">🎓</span> Consejos para Aprender Mejor
                    </h3>
                    <ul class="space-y-3">
                        <li class="flex items-start gap-3">
                            <span class="text-2xl">👀</span>
                            <span class="text-gray-700"><strong>Observa con atención:</strong> Lee cada paso despacio y observa los ejemplos.</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="text-2xl">🔄</span>
                            <span class="text-gray-700"><strong>Repite:</strong> Puedes volver a leer las veces que necesites.</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="text-2xl">✋</span>
                            <span class="text-gray-700"><strong>Practica:</strong> Si puedes, practica con objetos reales o dibujos.</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="text-2xl">💬</span>
                            <span class="text-gray-700"><strong>Pregunta:</strong> Si algo no está claro, pide ayuda a tu tutor.</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="text-2xl">⏰</span>
                            <span class="text-gray-700"><strong>Toma descansos:</strong> Si te cansas, descansa un momento y vuelve.</span>
                        </li>
                    </ul>
                </div>
                
                <!-- Botones de Acción -->
                <div class="mt-8 grid grid-cols-1 md:grid-cols-3 gap-4">
                    <button onclick="window.print()" class="bg-blue-500 hover:bg-blue-600 text-white py-3 px-6 rounded-lg font-bold flex items-center justify-center gap-2 transition">
                        <span>🖨️</span> Imprimir
                    </button>
                    <button onclick="leerContenido()" class="bg-green-500 hover:bg-green-600 text-white py-3 px-6 rounded-lg font-bold flex items-center justify-center gap-2 transition">
                        <span>🔊</span> Leer en Voz Alta
                    </button>
                    <a href="?vista=estudiante_materiales" class="bg-purple-500 hover:bg-purple-600 text-white py-3 px-6 rounded-lg font-bold flex items-center justify-center gap-2 transition">
                        <span>📚</span> Más Materiales
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function leerContenido() {
            const titulo = "<?= addslashes($material['titulo']) ?>";
            const descripcion = "<?= addslashes($material['descripcion']) ?>";
            const contenido = "<?= addslashes($material['contenido_tea']) ?>";
            
            const textoCompleto = `${titulo}. ${descripcion}. ${contenido}`;
            
            if ('speechSynthesis' in window) {
                window.speechSynthesis.cancel();
                const utterance = new SpeechSynthesisUtterance(textoCompleto);
                utterance.lang = 'es-MX';
                utterance.rate = 0.8;
                utterance.pitch = 1.0;
                window.speechSynthesis.speak(utterance);
                
                alert('📢 Reproduciendo contenido en voz alta. Presiona el botón nuevamente para detener.');
            } else {
                alert('❌ Tu navegador no soporta la lectura en voz alta.');
            }
        }
        
        // Detener lectura al salir de la página
        window.addEventListener('beforeunload', function() {
            if ('speechSynthesis' in window) {
                window.speechSynthesis.cancel();
            }
        });
    </script>
</body>
</html>
        <?php
        exit;
        endif;
    }
    
    // RENDERIZAR JUEGOS INDIVIDUALES (código anterior de juegos se mantiene igual)
    if ($juego === 'vocales') {
        $vocales = ['A', 'E', 'I', 'O', 'U'];
        $vocal_actual = $_POST['vocal_mostrada'] ?? $vocales[array_rand($vocales)];
        $resultado = '';
        
        if (isset($_POST['reproducir_vocal'])) {
            // La vocal se reproducirá con JavaScript
        }
        
        if (isset($_POST['siguiente_vocal'])) {
            $vocal_actual = $vocales[array_rand($vocales)];
        }
        
        if (isset($_POST['finalizar_vocales'])) {
            $puntuacion = 100;
            guardarCalificacionJuego($conn, $_SESSION['estudiante_id'], 'Vocales', $puntuacion, true);
            header("Location: ?vista=estudiante_juegos&mensaje=vocales_completo");
            exit;
        }
        ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Juego de Vocales - Plataforma TEA</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        .vocal-display { font-size: 120px; font-weight: bold; animation: pulse 2s infinite; }
        @keyframes pulse { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.1); } }
    </style>
</head>
<body class="bg-gradient-to-br from-yellow-100 to-orange-100 min-h-screen p-8">
    <div class="max-w-4xl mx-auto">
        <div class="bg-white rounded-2xl shadow-2xl p-8">
            <div class="flex justify-between items-center mb-8">
                <h1 class="text-4xl font-bold text-orange-600">🗣️ Aprende las Vocales</h1>
                <a href="?vista=estudiante_juegos" class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg font-bold">
                    ← Volver
                </a>
            </div>
            
            <div class="text-center mb-8">
                <div class="vocal-display text-orange-500 mb-6"><?= $vocal_actual ?></div>
                <p class="text-2xl text-gray-700 mb-8">Presiona el botón para escuchar la vocal</p>
            </div>
            
            <form method="POST" class="space-y-4">
                <input type="hidden" name="vocal_mostrada" value="<?= $vocal_actual ?>">
                
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <button type="button" onclick="reproducirVocal('<?= $vocal_actual ?>')" 
                            class="bg-blue-500 hover:bg-blue-600 text-white py-4 rounded-xl font-bold text-xl">
                        🔊 Escuchar
                    </button>
                    
                    <button type="submit" name="siguiente_vocal"
                            class="bg-green-500 hover:bg-green-600 text-white py-4 rounded-xl font-bold text-xl">
                        ➡️ Siguiente
                    </button>
                    
                    <button type="submit" name="finalizar_vocales"
                            class="bg-purple-500 hover:bg-purple-600 text-white py-4 rounded-xl font-bold text-xl">
                        ✅ Terminar
                    </button>
                </div>
            </form>
            
            <div class="mt-8 p-6 bg-yellow-50 rounded-xl">
                <h3 class="font-bold text-lg mb-3">📚 Todas las Vocales:</h3>
                <div class="flex justify-around text-5xl font-bold text-orange-500">
                    <?php foreach ($vocales as $v): ?>
                        <span class="cursor-pointer hover:text-orange-700 transition transform hover:scale-110" onclick="reproducirVocal('<?= $v ?>')"><?= $v ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function reproducirVocal(vocal) {
            const texto = `vocal ${vocal}`;
            const utterance = new SpeechSynthesisUtterance(texto);
            utterance.lang = 'es-MX';
            utterance.rate = 0.8;
            speechSynthesis.speak(utterance);
        }
    </script>
</body>
</html>
        <?php
        exit;
    }
    
    // JUEGO: Colores y Formas
    if ($juego === 'colores') {
        $colores = [
            ['nombre' => 'rojo', 'codigo' => '#FF0000'],
            ['nombre' => 'azul', 'codigo' => '#0000FF'],
            ['nombre' => 'verde', 'codigo' => '#00FF00'],
            ['nombre' => 'amarillo', 'codigo' => '#FFFF00'],
            ['nombre' => 'naranja', 'codigo' => '#FFA500']
        ];
        
        $formas = [
            ['nombre' => 'cuadrado', 'clip' => 'none'],
            ['nombre' => 'círculo', 'clip' => 'circle(50%)'],
            ['nombre' => 'triángulo', 'clip' => 'polygon(50% 0%, 0% 100%, 100% 100%)']
        ];
        
        $color_actual = $colores[array_rand($colores)];
        $forma_actual = $formas[array_rand($formas)];
        
        if (isset($_POST['cambiar_figura'])) {
            $color_actual = $colores[array_rand($colores)];
            $forma_actual = $formas[array_rand($formas)];
        }
        
        if (isset($_POST['finalizar_colores'])) {
            $puntuacion = 100;
            guardarCalificacionJuego($conn, $_SESSION['estudiante_id'], 'Colores y Formas', $puntuacion, true);
            header("Location: ?vista=estudiante_juegos&mensaje=colores_completo");
            exit;
        }
        ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Colores y Formas - Plataforma TEA</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gradient-to-br from-pink-100 to-purple-100 min-h-screen p-8">
    <div class="max-w-4xl mx-auto">
        <div class="bg-white rounded-2xl shadow-2xl p-8">
            <div class="flex justify-between items-center mb-8">
                <h1 class="text-4xl font-bold text-purple-600">🎨 Colores y Formas</h1>
                <a href="?vista=estudiante_juegos" class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg font-bold">
                    ← Volver
                </a>
            </div>
            
            <div class="text-center mb-8">
                <div class="flex justify-center items-center mb-6">
                    <div style="width: 200px; height: 200px; background-color: <?= $color_actual['codigo'] ?>; clip-path: <?= $forma_actual['clip'] ?>; transition: all 0.4s;"></div>
                </div>
                <p class="text-3xl font-bold text-gray-800 mb-4"><?= ucfirst($forma_actual['nombre']) ?> <?= $color_actual['nombre'] ?></p>
            </div>
            
            <form method="POST" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <button type="submit" name="cambiar_figura"
                            class="bg-blue-500 hover:bg-blue-600 text-white py-4 rounded-xl font-bold text-xl">
                        🔄 Cambiar
                    </button>
                    
                    <button type="button" onclick="hablar('<?= $forma_actual['nombre'] ?> <?= $color_actual['nombre'] ?>')"
                            class="bg-green-500 hover:bg-green-600 text-white py-4 rounded-xl font-bold text-xl">
                        🔊 Escuchar
                    </button>
                    
                    <button type="submit" name="finalizar_colores"
                            class="bg-purple-500 hover:bg-purple-600 text-white py-4 rounded-xl font-bold text-xl">
                        ✅ Terminar
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        function hablar(texto) {
            const utterance = new SpeechSynthesisUtterance(texto);
            utterance.lang = 'es-MX';
            speechSynthesis.speak(utterance);
        }
    </script>
</body>
</html>
        <?php
        exit;
    }
    
    // JUEGO: Matemáticas Básicas
    if ($juego === 'matematicas') {
        $puntuacion_actual = $_SESSION['matematicas_puntos'] ?? 0;
        $problemas_resueltos = $_SESSION['matematicas_resueltos'] ?? 0;
        
        if (isset($_POST['verificar_matematicas'])) {
            $num1 = intval($_POST['num1']);
            $num2 = intval($_POST['num2']);
            $operacion = $_POST['operacion'];
            $respuesta_usuario = intval($_POST['respuesta']);
            
            $respuesta_correcta = 0;
            switch ($operacion) {
                case '+': $respuesta_correcta = $num1 + $num2; break;
                case '-': $respuesta_correcta = $num1 - $num2; break;
                case '*': $respuesta_correcta = $num1 * $num2; break;
            }
            
            if ($respuesta_usuario === $respuesta_correcta) {
                $puntuacion_actual += 10;
                $_SESSION['matematicas_puntos'] = $puntuacion_actual;
                $resultado = '✅ ¡Correcto! +10 puntos';
            } else {
                $resultado = "❌ Incorrecto. La respuesta correcta era: $respuesta_correcta";
            }
            
            $problemas_resueltos++;
            $_SESSION['matematicas_resueltos'] = $problemas_resueltos;
        }
        
        if (isset($_POST['finalizar_matematicas'])) {
            guardarCalificacionJuego($conn, $_SESSION['estudiante_id'], 'Matemáticas', $puntuacion_actual, true);
            unset($_SESSION['matematicas_puntos'], $_SESSION['matematicas_resueltos']);
            header("Location: ?vista=estudiante_juegos&mensaje=matematicas_completo");
            exit;
        }
        
        // Generar nuevo problema
        $num1 = rand(1, 20);
        $num2 = rand(1, 20);
        $operaciones = ['+', '-', '*'];
        $operacion_actual = $operaciones[array_rand($operaciones)];
        
        if ($operacion_actual === '-' && $num2 > $num1) {
            $temp = $num1;
            $num1 = $num2;
            $num2 = $temp;
        }
        ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Matemáticas - Plataforma TEA</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gradient-to-br from-blue-100 to-green-100 min-h-screen p-8">
    <div class="max-w-4xl mx-auto">
        <div class="bg-white rounded-2xl shadow-2xl p-8">
            <div class="flex justify-between items-center mb-8">
                <h1 class="text-4xl font-bold text-blue-600">🧮 Juegos Matemáticos</h1>
                <div class="text-right">
                    <p class="text-2xl font-bold text-green-600">🏆 <?= $puntuacion_actual ?> puntos</p>
                    <p class="text-sm text-gray-600">Problemas: <?= $problemas_resueltos ?></p>
                </div>
            </div>
            
            <div class="flex justify-end mb-6">
                <a href="?vista=estudiante_juegos" class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg font-bold">
                    ← Volver
                </a>
            </div>
            
            <?php if (isset($resultado)): ?>
                <div class="<?= strpos($resultado, '✅') !== false ? 'bg-green-100 border-green-500' : 'bg-red-100 border-red-500' ?> border-l-4 p-4 mb-6 rounded">
                    <p class="font-bold text-lg"><?= $resultado ?></p>
                </div>
            <?php endif; ?>
            
            <div class="bg-gradient-to-r from-blue-500 to-purple-500 text-white p-8 rounded-xl mb-6">
                <p class="text-center text-6xl font-bold mb-4">
                    <?= $num1 ?> <?= $operacion_actual ?> <?= $num2 ?> = ?
                </p>
            </div>
            
            <form method="POST" class="space-y-6">
                <input type="hidden" name="num1" value="<?= $num1 ?>">
                <input type="hidden" name="num2" value="<?= $num2 ?>">
                <input type="hidden" name="operacion" value="<?= $operacion_actual ?>">
                
                <div>
                    <label class="block text-2xl font-bold text-gray-700 mb-3 text-center">Tu respuesta:</label>
                    <input type="number" name="respuesta" required autofocus
                           class="w-full px-6 py-4 border-4 border-blue-300 rounded-xl text-center text-4xl font-bold focus:ring-4 focus:ring-blue-500">
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <button type="submit" name="verificar_matematicas"
                            class="bg-green-500 hover:bg-green-600 text-white py-4 rounded-xl font-bold text-xl">
                        ✓ Verificar
                    </button>
                    
                    <button type="submit" name="finalizar_matematicas"
                            class="bg-purple-500 hover:bg-purple-600 text-white py-4 rounded-xl font-bold text-xl">
                        💾 Guardar y Salir
                    </button>
                </div>
            </form>
            
            <div class="mt-8 p-6 bg-blue-50 rounded-xl">
                <h3 class="font-bold text-lg mb-3">💡 Consejos:</h3>
                <ul class="space-y-2 text-gray-700">
                    <li>• Suma (+): Juntar dos números</li>
                    <li>• Resta (-): Quitar un número de otro</li>
                    <li>• Multiplicación (×): Sumar un número varias veces</li>
                    <li>• ¡Cada respuesta correcta vale 10 puntos!</li>
                </ul>
            </div>
        </div>
    </div>
</body>
</html>
        <?php
        exit;
    }
    
    // JUEGO: Encuentra la Figura
    if ($juego === 'figuras') {
        $figuras = ["cuadrado", "circulo", "triangulo", "rectangulo", "rombo"];
        $figuraCorrecta = $_POST['figuraCorrecta'] ?? $figuras[array_rand($figuras)];
        $intentos = $_SESSION['figuras_intentos'] ?? 0;
        $aciertos = $_SESSION['figuras_aciertos'] ?? 0;
        
        if (isset($_POST['eleccion'])) {
            $eleccion = $_POST['eleccion'];
            $intentos++;
            $_SESSION['figuras_intentos'] = $intentos;
            
            if ($eleccion === $figuraCorrecta) {
                $mensaje = "✅ ¡Correcto! Era el $figuraCorrecta.";
                $aciertos++;
                $_SESSION['figuras_aciertos'] = $aciertos;
                $figuraCorrecta = $figuras[array_rand($figuras)];
            } else {
                $mensaje = "❌ Incorrecto. Era el $figuraCorrecta. Inténtalo de nuevo.";
                $figuraCorrecta = $figuras[array_rand($figuras)];
            }
        }
        
        if (isset($_POST['finalizar_figuras'])) {
            $puntuacion = $intentos > 0 ? round(($aciertos / $intentos) * 100) : 0;
            guardarCalificacionJuego($conn, $_SESSION['estudiante_id'], 'Encuentra la Figura', $puntuacion, true);
            unset($_SESSION['figuras_intentos'], $_SESSION['figuras_aciertos']);
            header("Location: ?vista=estudiante_juegos&mensaje=figuras_completo");
            exit;
        }
        ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Encuentra la Figura - Plataforma TEA</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        .cuadrado { width: 80px; height: 80px; background-color: #ff5c5c; }
        .circulo { width: 90px; height: 90px; background-color: #3dc2ff; border-radius: 50%; }
        .triangulo { width: 0; height: 0; border-left: 45px solid transparent; border-right: 45px solid transparent; border-bottom: 80px solid #4cff6f; }
        .rectangulo { width: 100px; height: 60px; background-color: #ffb347; }
        .rombo { width: 80px; height: 80px; background-color: #9c6bff; transform: rotate(45deg); }
        .figura-btn { transition: transform 0.2s; }
        .figura-btn:hover { transform: scale(1.1); }
    </style>
</head>
<body class="bg-gradient-to-br from-purple-100 to-pink-100 min-h-screen p-8">
    <div class="max-w-6xl mx-auto">
        <div class="bg-white rounded-2xl shadow-2xl p-8">
            <div class="flex justify-between items-center mb-8">
                <h1 class="text-4xl font-bold text-purple-600">🔷 Encuentra la Figura</h1>
                <div class="text-right">
                    <p class="text-xl font-bold text-green-600">✓ Aciertos: <?= $aciertos ?></p>
                    <p class="text-sm text-gray-600">Intentos: <?= $intentos ?></p>
                </div>
            </div>
            
            <div class="flex justify-end mb-6">
                <form method="POST" class="inline">
                    <button type="submit" name="finalizar_figuras" class="bg-purple-500 hover:bg-purple-600 text-white px-6 py-3 rounded-lg font-bold mr-2">
                        💾 Guardar
                    </button>
                </form>
                <a href="?vista=estudiante_juegos" class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg font-bold inline-block">
                    ← Volver
                </a>
            </div>
            
            <?php if (isset($mensaje)): ?>
                <div class="<?= strpos($mensaje, '✅') !== false ? 'bg-green-100 border-green-500' : 'bg-yellow-100 border-yellow-500' ?> border-l-4 p-4 mb-6 rounded">
                    <p class="font-bold text-lg"><?= $mensaje ?></p>
                </div>
            <?php endif; ?>
            
            <div class="bg-gradient-to-r from-purple-500 to-pink-500 text-white p-6 rounded-xl mb-8 text-center">
                <p class="text-3xl font-bold">👉 Encuentra: <?= strtoupper($figuraCorrecta) ?></p>
            </div>
            
            <form method="POST">
                <div class="grid grid-cols-2 md:grid-cols-5 gap-6 mb-8">
                    <?php
                    shuffle($figuras);
                    foreach ($figuras as $figura): ?>
                        <button type="submit" name="eleccion" value="<?= $figura ?>" 
                                class="figura-btn bg-white hover:bg-gray-100 p-8 rounded-xl shadow-lg flex items-center justify-center">
                            <div class="<?= $figura ?>"></div>
                        </button>
                    <?php endforeach; ?>
                </div>
                <input type="hidden" name="figuraCorrecta" value="<?= $figuraCorrecta ?>">
            </form>
            
            <div class="mt-8 p-6 bg-purple-50 rounded-xl">
                <h3 class="font-bold text-lg mb-3">📚 Aprende las figuras:</h3>
                <div class="grid grid-cols-2 md:grid-cols-5 gap-4 text-center">
                    <div><div class="cuadrado mx-auto mb-2"></div><p class="font-bold">Cuadrado</p></div>
                    <div><div class="circulo mx-auto mb-2"></div><p class="font-bold">Círculo</p></div>
                    <div><div class="triangulo mx-auto mb-2"></div><p class="font-bold">Triángulo</p></div>
                    <div><div class="rectangulo mx-auto mb-2"></div><p class="font-bold">Rectángulo</p></div>
                    <div><div class="rombo mx-auto mb-2"></div><p class="font-bold">Rombo</p></div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
        <?php
        exit;
    }
    
    // JUEGO: Números 1-10
    if ($juego === 'numeros') {
        ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Números 1-10 - Plataforma TEA</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        .tile { transition: all 0.3s; cursor: pointer; }
        .tile:hover { transform: scale(1.1); }
        .tile.correct { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; }
        .tile.wrong { animation: shake 0.5s; }
        @keyframes shake { 0%, 100% { transform: translateX(0); } 25% { transform: translateX(-10px); } 75% { transform: translateX(10px); } }
    </style>
</head>
<body class="bg-gradient-to-br from-indigo-100 to-purple-100 min-h-screen p-8">
    <div class="max-w-6xl mx-auto">
        <div class="bg-white rounded-2xl shadow-2xl p-8">
            <div class="flex justify-between items-center mb-8">
                <h1 class="text-4xl font-bold text-indigo-600">🔢 Aprende los Números</h1>
                <a href="?vista=estudiante_juegos" class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg font-bold">
                    ← Volver
                </a>
            </div>
            
            <div class="grid grid-cols-2 gap-6 mb-8">
                <div class="bg-gradient-to-r from-blue-500 to-purple-500 text-white p-6 rounded-xl">
                    <p class="text-sm uppercase font-bold mb-2">Modo de Juego</p>
                    <p id="modeLabel" class="text-2xl font-bold">Práctica</p>
                </div>
                <div class="bg-gradient-to-r from-green-500 to-teal-500 text-white p-6 rounded-xl">
                    <p class="text-sm uppercase font-bold mb-2">Puntuación</p>
                    <p id="score" class="text-4xl font-bold">0</p>
                    <p class="text-sm">Aciertos: <span id="hits">0</span> | Errores: <span id="misses">0</span></p>
                </div>
            </div>
            
            <div class="bg-yellow-50 p-6 rounded-xl mb-6">
                <p class="text-sm font-bold mb-2">Número Objetivo:</p>
                <p id="target" class="text-7xl font-bold text-center text-yellow-600">—</p>
            </div>
            
            <div id="board" class="grid grid-cols-5 gap-4 mb-6"></div>
            
            <div class="flex gap-4 justify-center mb-6">
                <button id="practiceBtn" class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-bold">
                    📖 Modo Práctica
                </button>
                <button id="quizBtn" class="bg-green-500 hover:bg-green-600 text-white px-6 py-3 rounded-lg font-bold">
                    🎯 Modo Quiz
                </button>
                <button id="shuffle" class="bg-purple-500 hover:bg-purple-600 text-white px-6 py-3 rounded-lg font-bold">
                    🔀 Barajar
                </button>
                <button id="saveGame" class="bg-orange-500 hover:bg-orange-600 text-white px-6 py-3 rounded-lg font-bold">
                    💾 Guardar
                </button>
            </div>
            
            <div class="bg-indigo-50 p-6 rounded-xl">
                <h3 class="font-bold text-lg mb-3">📖 Instrucciones:</h3>
                <ul class="space-y-2 text-gray-700">
                    <li>• <strong>Práctica:</strong> Toca un número para escucharlo</li>
                    <li>• <strong>Quiz:</strong> Encuentra el número que aparece arriba</li>
                    <li>• ¡Cada acierto suma 10 puntos!</li>
                </ul>
            </div>
        </div>
    </div>
    
    <script>
        const numbers = [1,2,3,4,5,6,7,8,9,10];
        const words = {1:"uno",2:"dos",3:"tres",4:"cuatro",5:"cinco",6:"seis",7:"siete",8:"ocho",9:"nueve",10:"diez"};
        let mode = 'practice';
        let score = 0, hits = 0, misses = 0, targetNumber = null;
        
        function speak(text) {
            const utter = new SpeechSynthesisUtterance(text);
            utter.lang = 'es-MX';
            speechSynthesis.speak(utter);
        }
        
        function createBoard() {
            const board = document.getElementById('board');
            board.innerHTML = '';
            const shuffled = [...numbers].sort(() => Math.random() - 0.5);
            
            shuffled.forEach(n => {
                const tile = document.createElement('div');
                tile.className = 'tile bg-white hover:bg-gray-100 rounded-xl shadow-lg flex items-center justify-center text-5xl font-bold h-24';
                tile.textContent = n;
                tile.onclick = () => handleClick(n, tile);
                board.appendChild(tile);
            });
        }
        
        function handleClick(num, tile) {
            if (mode === 'practice') {
                speak(words[num]);
                tile.classList.add('correct');
                setTimeout(() => tile.classList.remove('correct'), 500);
            } else {
                if (num === targetNumber) {
                    tile.classList.add('correct');
                    speak('¡Correcto!');
                    score += 10;
                    hits++;
                    updateStats();
                    setTimeout(nextQuestion, 1000);
                } else {
                    tile.classList.add('wrong');
                    speak('Intenta de nuevo');
                    misses++;
                    updateStats();
                    setTimeout(() => tile.classList.remove('wrong'), 500);
                }
            }
        }
        
        function nextQuestion() {
            targetNumber = numbers[Math.floor(Math.random() * numbers.length)];
            document.getElementById('target').textContent = targetNumber;
            document.querySelectorAll('.tile').forEach(t => t.classList.remove('correct'));
        }
        
        function updateStats() {
            document.getElementById('score').textContent = score;
            document.getElementById('hits').textContent = hits;
            document.getElementById('misses').textContent = misses;
        }
        
        document.getElementById('practiceBtn').onclick = () => {
            mode = 'practice';
            document.getElementById('modeLabel').textContent = 'Práctica';
            document.getElementById('target').textContent = '—';
        };
        
        document.getElementById('quizBtn').onclick = () => {
            mode = 'quiz';
            document.getElementById('modeLabel').textContent = 'Quiz';
            nextQuestion();
        };
        
        document.getElementById('shuffle').onclick = createBoard;
        
        document.getElementById('saveGame').onclick = () => {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="guardar_juego" value="1">
                <input type="hidden" name="juego_nombre" value="Números 1-10">
                <input type="hidden" name="puntuacion" value="${score}">
                <input type="hidden" name="completado" value="1">
            `;
            document.body.appendChild(form);
            form.submit();
        };
        
        createBoard();
    </script>
</body>
</html>
        <?php
        exit;
    }
    
    // JUEGO: Sopa de Letras
    if ($juego === 'sopa') {
        $words = ["SOL", "LUNA", "CASA", "GATO", "PERRO"];
        $size = 10;
        $grid = array_fill(0, $size, array_fill(0, $size, ''));
        
        foreach ($words as $word) {
            $placed = false;
            $attempts = 0;
            while (!$placed && $attempts < 20) {
                $x = rand(0, $size - strlen($word));
                $y = rand(0, $size - 1);
                $canPlace = true;
                
                for ($i = 0; $i < strlen($word); $i++) {
                    if ($grid[$y][$x + $i] !== '' && $grid[$y][$x + $i] !== $word[$i]) {
                        $canPlace = false;
                        break;
                    }
                }
                
                if ($canPlace) {
                    for ($i = 0; $i < strlen($word); $i++) {
                        $grid[$y][$x + $i] = $word[$i];
                    }
                    $placed = true;
                }
                $attempts++;
            }
        }
        
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($grid[$y][$x] === '') {
                    $grid[$y][$x] = chr(rand(65, 90));
                }
            }
        }
        
        $grid_json = json_encode($grid);
        $words_json = json_encode($words);
        ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sopa de Letras - Plataforma TEA</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        td { width: 40px; height: 40px; text-align: center; border: 1px solid #ccc; font-size: 18px; cursor: pointer; user-select: none; transition: 0.2s; }
        td:hover { background-color: #e0f2fe; }
        td.selected { background-color: #fef08a; }
        td.correct { background-color: #86efac; font-weight: bold; }
        .found { text-decoration: line-through; color: gray; }
    </style>
</head>
<body class="bg-gradient-to-br from-green-100 to-blue-100 min-h-screen p-8">
    <div class="max-w-6xl mx-auto">
        <div class="bg-white rounded-2xl shadow-2xl p-8">
            <div class="flex justify-between items-center mb-8">
                <h1 class="text-4xl font-bold text-green-600">🧩 Sopa de Letras</h1>
                <a href="?vista=estudiante_juegos" class="bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg font-bold">
                    ← Volver
                </a>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <div class="md:col-span-2">
                    <table class="mx-auto bg-white shadow-lg" id="grid"></table>
                </div>
                
                <div>
                    <div class="bg-blue-50 p-6 rounded-xl">
                        <h3 class="font-bold text-xl mb-4">🔍 Palabras a encontrar:</h3>
                        <ul id="words" class="space-y-2 text-lg"></ul>
                    </div>
                    
                    <div class="mt-6 bg-green-50 p-6 rounded-xl">
                        <p class="text-sm text-gray-700">💡 Haz clic en las letras para seleccionarlas y formar palabras</p>
                    </div>
                    
                    <button onclick="saveGame()" class="w-full mt-6 bg-purple-500 hover:bg-purple-600 text-white py-3 rounded-lg font-bold">
                        💾 Guardar Progreso
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        const gridData = <?= $grid_json ?>;
        const words = <?= $words_json ?>;
        const gridElem = document.getElementById("grid");
        const wordListElem = document.getElementById("words");
        let selectedCells = [];
        let foundWords = 0;
        
        gridData.forEach((row, y) => {
            const tr = document.createElement("tr");
            row.forEach((letter, x) => {
                const td = document.createElement("td");
                td.textContent = letter;
                td.dataset.x = x;
                td.dataset.y = y;
                td.onclick = () => toggleSelect(td);
                tr.appendChild(td);
            });
            gridElem.appendChild(tr);
        });
        
        words.forEach(word => {
            const li = document.createElement("li");
            li.textContent = word;
            li.id = "word-" + word;
            li.className = "font-bold";
            wordListElem.appendChild(li);
        });
        
        function toggleSelect(cell) {
            if (cell.classList.contains("correct")) return;
            
            if (cell.classList.contains("selected")) {
                cell.classList.remove("selected");
                selectedCells = selectedCells.filter(c => c !== cell);
            } else {
                cell.classList.add("selected");
                selectedCells.push(cell);
            }
            
            checkSelection();
        }
        
        function checkSelection() {
            const selectedWord = selectedCells.map(cell => cell.textContent).join('');
            const reversed = selectedWord.split('').reverse().join('');
            const foundWord = words.find(word => word === selectedWord || word === reversed);
            
            if (foundWord) {
                selectedCells.forEach(cell => {
                    cell.classList.remove("selected");
                    cell.classList.add("correct");
                });
                document.getElementById("word-" + foundWord).classList.add("found");
                selectedCells = [];
                foundWords++;
                
                if (foundWords === words.length) {
                    setTimeout(() => {
                        alert('¡Felicidades! Encontraste todas las palabras 🎉');
                        saveGame();
                    }, 500);
                }
            }
        }
        
        function saveGame() {
            const score = (foundWords / words.length) * 100;
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="guardar_juego" value="1">
                <input type="hidden" name="juego_nombre" value="Sopa de Letras">
                <input type="hidden" name="puntuacion" value="${Math.round(score)}">
                <input type="hidden" name="completado" value="${foundWords === words.length ? 1 : 0}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
    </script>
</body>
</html>
        <?php
        exit;
    }
    
    // PANEL PRINCIPAL DE ESTUDIANTE
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Espacio - Plataforma TEA</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        .sidebar { min-height: 100vh; }
        .nav-item.active { background-color: rgba(255,255,255,0.2); border-left: 4px solid white; }
        .badge-notification { position: absolute; top: 8px; right: 8px; }
    </style>
</head>
<body class="bg-gradient-to-br from-blue-100 to-green-100">
    
    <div class="flex">
        <div class="w-64 bg-gradient-to-b from-blue-600 to-green-600 text-white sidebar relative">
            <div class="p-4">
                <h1 class="text-2xl font-bold">🎓 Mi Espacio</h1>
                <p class="text-sm opacity-75">Plataforma TEA</p>
            </div>
           
            <div class="px-4 py-3 bg-blue-700 bg-opacity-50 mx-2 rounded-lg">
                <p class="text-xs font-bold mb-1">👤 Estudiante</p>
                <p class="text-sm font-bold"><?= htmlspecialchars($_SESSION['estudiante_nombre']) ?></p>
                <p class="text-xs opacity-75">Grado: <?= $estudiante_info['grado_escolar'] ?></p>
            </div>
           
            <nav class="mt-8">
                <a href="?vista=estudiante_home" class="nav-item <?= $vista == 'estudiante_home' ? 'active' : '' ?> flex items-center gap-3 px-4 py-3 hover:bg-blue-700 transition">
                    <span>🏠</span> Inicio
                </a>
                <a href="?vista=estudiante_materiales" class="nav-item <?= $vista == 'estudiante_materiales' ? 'active' : '' ?> flex items-center gap-3 px-4 py-3 hover:bg-blue-700 transition">
                    <span>📚</span> Materiales TEA
                </a>
                <a href="?vista=estudiante_juegos" class="nav-item <?= $vista == 'estudiante_juegos' ? 'active' : '' ?> flex items-center gap-3 px-4 py-3 hover:bg-blue-700 transition">
                    <span>🎮</span> Juegos
                </a>
                <a href="?vista=estudiante_calificaciones" class="nav-item <?= $vista == 'estudiante_calificaciones' ? 'active' : '' ?> flex items-center gap-3 px-4 py-3 hover:bg-blue-700 transition">
                    <span>⭐</span> Mis Calificaciones
                </a>
                <a href="?vista=estudiante_mensajes" class="nav-item <?= $vista == 'estudiante_mensajes' ? 'active' : '' ?> flex items-center gap-3 px-4 py-3 hover:bg-blue-700 transition relative">
                    <span>💬</span> Mensajes
                    <?php if ($mensajes_no_leidos > 0): ?>
                        <span class="badge-notification bg-red-500 text-white text-xs rounded-full w-6 h-6 flex items-center justify-center font-bold">
                            <?= $mensajes_no_leidos ?>
                        </span>
                    <?php endif; ?>
                </a>
            </nav>
           
            <div class="absolute bottom-4 left-4 right-4">
                <form method="POST">
                    <button type="submit" name="logout" class="w-full bg-red-500 hover:bg-red-600 text-white py-2 px-4 rounded-lg text-sm font-medium transition">
                        🚪 Salir
                    </button>
                </form>
            </div>
        </div>
       
        <div class="flex-1 p-8">
           
            <?php if (isset($_GET['mensaje'])): ?>
                <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-4 rounded">
                    <?php 
                    $mensajes_juego = [
                        'vocales_completo' => '🎉 ¡Juego de Vocales completado! Puntuación guardada.',
                        'colores_completo' => '🎉 ¡Colores y Formas completado! Puntuación guardada.',
                        'matematicas_completo' => '🎉 ¡Matemáticas completado! Puntuación guardada.',
                        'figuras_completo' => '🎉 ¡Encuentra la Figura completado! Puntuación guardada.',
                    ];
                    echo $mensajes_juego[$_GET['mensaje']] ?? '✅ Acción completada';
                    ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['mensaje_juego'])): ?>
                <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-4 rounded">
                    <?= htmlspecialchars($_SESSION['mensaje_juego']) ?>
                </div>
                <?php unset($_SESSION['mensaje_juego']); ?>
            <?php endif; ?>
           
            <?php
            if ($vista == 'estudiante_home'): 
                $total_materiales_grado = $conn->query("SELECT COUNT(*) as total FROM MATERIAL WHERE activo = TRUE AND grado_objetivo = '{$estudiante_info['grado_escolar']}'")->fetch_assoc()['total'];
                $total_juegos = 6;
                
                $suma_calif = 0;
                $count_calif = 0;
                $mis_calificaciones->data_seek(0);
                while ($c = $mis_calificaciones->fetch_assoc()) {
                    $suma_calif += $c['calificacion'];
                    $count_calif++;
                }
                $mi_promedio = $count_calif > 0 ? $suma_calif / $count_calif : 0;
                
                $juegos_jugados = $mis_juegos->num_rows;
            ?>
               
                <div class="bg-gradient-to-r from-blue-500 to-green-500 rounded-xl p-8 text-white mb-6 shadow-xl">
                    <h1 class="text-4xl font-bold mb-2">¡Hola, <?= htmlspecialchars(explode(' ', $_SESSION['estudiante_nombre'])[0]) ?>! 🎉</h1>
                    <p class="text-lg opacity-90">Bienvenido a tu espacio de aprendizaje adaptado TEA</p>
                </div>
               
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
                    <div class="bg-white p-6 rounded-lg shadow-lg border-t-4 border-blue-500">
                        <div class="text-4xl mb-2">📚</div>
                        <h3 class="font-bold text-lg text-gray-700">Materiales</h3>
                        <p class="text-3xl font-bold text-blue-600"><?= $total_materiales_grado ?></p>
                        <p class="text-sm text-gray-500">para tu grado</p>
                    </div>
                    <div class="bg-white p-6 rounded-lg shadow-lg border-t-4 border-green-500">
                        <div class="text-4xl mb-2">🎮</div>
                        <h3 class="font-bold text-lg text-gray-700">Juegos</h3>
                        <p class="text-3xl font-bold text-green-600"><?= $total_juegos ?></p>
                        <p class="text-sm text-gray-500">para jugar</p>
                    </div>
                    <div class="bg-white p-6 rounded-lg shadow-lg border-t-4 border-purple-500">
                        <div class="text-4xl mb-2">⭐</div>
                        <h3 class="font-bold text-lg text-gray-700">Mi Promedio</h3>
                        <p class="text-3xl font-bold text-purple-600"><?= number_format($mi_promedio, 1) ?></p>
                        <p class="text-sm text-gray-500">calificación</p>
                    </div>
                    <div class="bg-white p-6 rounded-lg shadow-lg border-t-4 border-orange-500">
                        <div class="text-4xl mb-2">💬</div>
                        <h3 class="font-bold text-lg text-gray-700">Mensajes</h3>
                        <p class="text-3xl font-bold text-orange-600"><?= $mensajes_no_leidos ?></p>
                        <p class="text-sm text-gray-500">sin leer</p>
                    </div>
                </div>
               
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="bg-white p-6 rounded-lg shadow-lg">
                        <h2 class="text-2xl font-bold mb-4 text-gray-800">🚀 Accesos Rápidos</h2>
                        <div class="grid grid-cols-2 gap-3">
                            <a href="?vista=estudiante_materiales" class="p-4 bg-gradient-to-br from-blue-400 to-blue-600 hover:from-blue-500 hover:to-blue-700 rounded-lg text-center transition transform hover:scale-105 text-white shadow-md">
                                <div class="text-4xl mb-2">📚</div>
                                <span class="font-bold">Materiales TEA</span>
                            </a>
                            <a href="?vista=estudiante_juegos" class="p-4 bg-gradient-to-br from-green-400 to-green-600 hover:from-green-500 hover:to-green-700 rounded-lg text-center transition transform hover:scale-105 text-white shadow-md">
                                <div class="text-4xl mb-2">🎮</div>
                                <span class="font-bold">Juegos</span>
                            </a><a href="?vista=estudiante_calificaciones" class="p-4 bg-gradient-to-br from-purple-400 to-purple-600 hover:from-purple-500 hover:to-purple-700 rounded-lg text-center transition transform hover:scale-105 text-white shadow-md">
                                <div class="text-4xl mb-2">⭐</div>
                                <span class="font-bold">Calificaciones</span>
                            </a>
                            <a href="?vista=estudiante_mensajes" class="p-4 bg-gradient-to-br from-orange-400 to-orange-600 hover:from-orange-500 hover:to-orange-700 rounded-lg text-center transition transform hover:scale-105 text-white shadow-md relative">
                                <div class="text-4xl mb-2">💬</div>
                                <span class="font-bold">Mensajes</span>
                                <?php if ($mensajes_no_leidos > 0): ?>
                                    <span class="absolute top-1 right-1 bg-red-500 text-white text-xs rounded-full w-6 h-6 flex items-center justify-center font-bold">
                                        <?= $mensajes_no_leidos ?>
                                    </span>
                                <?php endif; ?>
                            </a>
                        </div>
                    </div>
                    
                    <div class="bg-white p-6 rounded-lg shadow-lg">
                        <h2 class="text-2xl font-bold mb-4 text-gray-800">💡 Consejos del Día</h2>
                        <div class="space-y-3">
                            <div class="p-3 bg-blue-50 rounded-lg border-l-4 border-blue-500">
                                <p class="font-medium text-blue-800">📖 Dedica 30 minutos diarios a leer</p>
                            </div>
                            <div class="p-3 bg-green-50 rounded-lg border-l-4 border-green-500">
                                <p class="font-medium text-green-800">🎮 Los juegos te ayudan a aprender jugando</p>
                            </div>
                            <div class="p-3 bg-purple-50 rounded-lg border-l-4 border-purple-500">
                                <p class="font-medium text-purple-800">⭐ ¡Cada día es una oportunidad para mejorar!</p>
                            </div>
                            <div class="p-3 bg-orange-50 rounded-lg border-l-4 border-orange-500">
                                <p class="font-medium text-orange-800">💬 Revisa tus mensajes regularmente</p>
                            </div>
                        </div>
                    </div>
                </div>
           
            <?php
            elseif ($vista == 'estudiante_materiales'):
                $filtro = $_GET['filtro'] ?? 'todas';
                $buscar = $_GET['buscar'] ?? '';
                $materiales_result = obtenerMaterialesTEA($conn, $estudiante_info['grado_escolar'], $filtro, $buscar);
            ?>
               
                <h2 class="text-3xl font-bold text-gray-800 mb-6">📚 Materiales Educativos Adaptados TEA</h2>
               
                <div class="bg-gradient-to-r from-blue-500 to-purple-600 text-white p-6 rounded-lg mb-6 shadow-lg">
                    <h3 class="text-2xl font-bold mb-2">✨ Materiales Especiales para Ti</h3>
                    <p class="opacity-90">Estos materiales están diseñados especialmente para tu grado (<?= $estudiante_info['grado_escolar'] ?>) y estilo de aprendizaje</p>
                </div>
                
                <div class="bg-white p-4 rounded-lg shadow-md mb-6">
                    <form method="GET" class="flex gap-4">
                        <input type="hidden" name="vista" value="estudiante_materiales">
                        <input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>" placeholder="Buscar materiales..." class="flex-1 border rounded-lg px-4 py-2">
                        <select name="filtro" class="border rounded-lg px-4 py-2">
                            <option value="todas">Todas las materias</option>
                            <?php
                            $materias->data_seek(0);
                            while ($materia = $materias->fetch_assoc()): ?>
                                <option value="<?= $materia['id_materia'] ?>" <?= $filtro == $materia['id_materia'] ? 'selected' : '' ?>>
                                    <?= $materia['icono'] . ' ' . $materia['nombre_materia'] ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                        <button type="submit" class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-2 rounded-lg">🔍 Buscar</button>
                    </form>
                </div>
               
                <?php if ($materiales_result->num_rows == 0): ?>
                    <div class="bg-yellow-50 border-l-4 border-yellow-400 p-6 rounded-lg">
                        <h3 class="font-bold text-lg mb-2">😕 No se encontraron materiales</h3>
                        <p class="text-gray-600">Intenta con otra búsqueda o categoría</p>
                    </div>
                <?php else: ?>
                
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <?php while ($material = $materiales_result->fetch_assoc()):
                        $colorMap = ['Básico' => 'green', 'Básico-Intermedio' => 'blue', 'Intermedio' => 'yellow', 'Intermedio-Avanzado' => 'orange', 'Avanzado' => 'red', 'Avanzado-Superior' => 'purple'];
                        $color = $colorMap[$material['nivel']] ?? 'gray';
                    ?>
                    <div class="bg-white rounded-lg shadow-md hover:shadow-xl transition overflow-hidden transform hover:scale-105">
                        <div class="bg-gradient-to-r from-<?= $color ?>-400 to-<?= $color ?>-500 p-6 text-white">
                            <div class="flex justify-between items-start mb-3">
                                <div class="text-4xl"><?= $material['icono'] ?></div>
                                <span class="bg-white bg-opacity-30 px-2 py-1 rounded-full text-xs font-bold">
                                    📖 <?= $material['grado_objetivo'] ?>
                                </span>
                            </div>
                            <h3 class="font-bold text-xl mb-2"><?= htmlspecialchars($material['titulo']) ?></h3>
                            <p class="text-sm opacity-90"><?= htmlspecialchars($material['nombre_materia']) ?></p>
                        </div>
                        <div class="p-4">
                            <p class="text-gray-600 text-sm mb-3"><?= htmlspecialchars($material['descripcion']) ?></p>
                            <div class="flex gap-2 mb-3 flex-wrap">
                                <span class="text-xs bg-<?= $color ?>-100 text-<?= $color ?>-700 px-2 py-1 rounded-full font-medium"><?= $material['tipo'] ?></span>
                                <span class="text-xs bg-purple-100 text-purple-700 px-2 py-1 rounded-full font-medium">🎯 <?= $material['nivel'] ?></span>
                                <span class="text-xs bg-gray-100 text-gray-700 px-2 py-1 rounded-full font-medium">⏱️ <?= $material['duracion'] ?></span>
                            </div>
                            <a href="?vista=estudiante_ver_material&material=<?= $material['id_material'] ?>" 
                               class="block w-full bg-<?= $color ?>-500 hover:bg-<?= $color ?>-600 text-white py-3 rounded-lg font-bold text-center">
                                👁️ Ver Material
                            </a>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
                
                <div class="mt-6 bg-white p-6 rounded-lg shadow-lg">
                    <h3 class="text-xl font-bold mb-4 text-gray-800">💡 ¿Cómo usar estos materiales?</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="flex items-start gap-3 p-4 bg-blue-50 rounded-lg">
                            <span class="text-3xl">1️⃣</span>
                            <div>
                                <h4 class="font-bold text-blue-800 mb-1">Elige un material</h4>
                                <p class="text-sm text-gray-700">Selecciona el tema que quieres aprender</p>
                            </div>
                        </div>
                        <div class="flex items-start gap-3 p-4 bg-green-50 rounded-lg">
                            <span class="text-3xl">2️⃣</span>
                            <div>
                                <h4 class="font-bold text-green-800 mb-1">Lee con calma</h4>
                                <p class="text-sm text-gray-700">Tómate tu tiempo, cada paso es importante</p>
                            </div>
                        </div>
                        <div class="flex items-start gap-3 p-4 bg-purple-50 rounded-lg">
                            <span class="text-3xl">3️⃣</span>
                            <div>
                                <h4 class="font-bold text-purple-800 mb-1">Usa las herramientas</h4>
                                <p class="text-sm text-gray-700">Puedes escuchar el contenido en voz alta</p>
                            </div>
                        </div>
                        <div class="flex items-start gap-3 p-4 bg-orange-50 rounded-lg">
                            <span class="text-3xl">4️⃣</span>
                            <div>
                                <h4 class="font-bold text-orange-800 mb-1">Practica</h4>
                                <p class="text-sm text-gray-700">Repite lo aprendido con los juegos</p>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
           
            <?php
            elseif ($vista == 'estudiante_juegos'):
                $estadisticas_juegos = [];
                $juegos_disponibles = [
                    ['nombre' => 'Vocales', 'icono' => '🗣️', 'color' => 'orange', 'descripcion' => 'Aprende las vocales con sonido'],
                    ['nombre' => 'Colores y Formas', 'icono' => '🎨', 'color' => 'pink', 'descripcion' => 'Identifica colores y figuras'],
                    ['nombre' => 'Matemáticas', 'icono' => '🧮', 'color' => 'blue', 'descripcion' => 'Practica sumas, restas y multiplicaciones'],
                    ['nombre' => 'Encuentra la Figura', 'icono' => '🔷', 'color' => 'purple', 'descripcion' => 'Encuentra las figuras geométricas'],
                    ['nombre' => 'Números 1-10', 'icono' => '🔢', 'color' => 'indigo', 'descripcion' => 'Aprende los números del 1 al 10'],
                    ['nombre' => 'Sopa de Letras', 'icono' => '🧩', 'color' => 'green', 'descripcion' => 'Encuentra palabras escondidas'],
                ];
                
                foreach ($juegos_disponibles as $juego_info) {
                    $stats = obtenerMejorPuntuacion($conn, $_SESSION['estudiante_id'], $juego_info['nombre']);
                    $estadisticas_juegos[$juego_info['nombre']] = $stats;
                }
                
                $juego_url = [
                    'Vocales' => 'vocales',
                    'Colores y Formas' => 'colores',
                    'Matemáticas' => 'matematicas',
                    'Encuentra la Figura' => 'figuras',
                    'Números 1-10' => 'numeros',
                    'Sopa de Letras' => 'sopa',
                ];
            ?>
               
                <h2 class="text-3xl font-bold text-gray-800 mb-6">🎮 Juegos Educativos</h2>
                
                <div class="bg-gradient-to-r from-purple-500 to-pink-500 text-white p-6 rounded-lg mb-6 shadow-lg">
                    <h3 class="text-2xl font-bold mb-2">¡Aprende Jugando! 🎉</h3>
                    <p class="opacity-90">Selecciona un juego y diviértete mientras aprendes. ¡Tu progreso se guarda automáticamente!</p>
                </div>
               
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <?php foreach ($juegos_disponibles as $juego): 
                        $stats = $estadisticas_juegos[$juego['nombre']];
                        $ha_jugado = $stats['veces_jugado'] > 0;
                    ?>
                    <div class="bg-white rounded-lg shadow-md hover:shadow-xl transition overflow-hidden transform hover:scale-105">
                        <div class="bg-gradient-to-r from-<?= $juego['color'] ?>-400 to-<?= $juego['color'] ?>-600 p-6 text-white relative">
                            <?php if ($ha_jugado): ?>
                            <div class="absolute top-2 right-2 bg-white text-<?= $juego['color'] ?>-600 px-2 py-1 rounded-full text-xs font-bold">
                                🏆 <?= $stats['mejor_puntuacion'] ?> pts
                            </div>
                            <?php endif; ?>
                            <div class="text-5xl mb-2"><?= $juego['icono'] ?></div>
                            <h3 class="font-bold text-xl"><?= htmlspecialchars($juego['nombre']) ?></h3>
                            <p class="text-sm opacity-90 mt-2"><?= $juego['descripcion'] ?></p>
                        </div>
                        <div class="p-4">
                            <?php if ($ha_jugado): ?>
                            <div class="mb-4 p-3 bg-<?= $juego['color'] ?>-50 rounded-lg">
                                <div class="flex justify-between items-center mb-1">
                                    <span class="text-sm font-medium">Tu mejor puntuación:</span>
                                    <span class="text-2xl font-bold text-<?= $juego['color'] ?>-600">⭐ <?= $stats['mejor_puntuacion'] ?></span>
                                </div>
                                <p class="text-xs text-gray-500">Veces jugado: <?= $stats['veces_jugado'] ?></p>
                            </div>
                            <?php else: ?>
                            <div class="mb-4 p-3 bg-yellow-50 rounded-lg border-l-4 border-yellow-400">
                                <p class="text-sm text-yellow-800 font-medium">✨ ¡Nuevo! Juega por primera vez</p>
                            </div>
                            <?php endif; ?>
                            
                            <a href="?vista=estudiante_juegos&juego=<?= $juego_url[$juego['nombre']] ?>" 
                               class="block w-full bg-gradient-to-r from-<?= $juego['color'] ?>-500 to-<?= $juego['color'] ?>-600 hover:from-<?= $juego['color'] ?>-600 hover:to-<?= $juego['color'] ?>-700 text-white py-3 rounded-lg font-bold text-center text-lg">
                                🎮 Jugar Ahora
                            </a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="mt-8 bg-white p-6 rounded-lg shadow-lg">
                    <h3 class="text-2xl font-bold mb-4 text-gray-800">📊 Tu Progreso en Juegos</h3>
                    <div class="space-y-3">
                        <?php 
                        $total_veces = 0;
                        $promedio_puntos = 0;
                        $count_jugados = 0;
                        foreach ($estadisticas_juegos as $nombre => $stats) {
                            $total_veces += $stats['veces_jugado'];
                            if ($stats['veces_jugado'] > 0) {
                                $promedio_puntos += $stats['mejor_puntuacion'];
                                $count_jugados++;
                            }
                        }
                        $promedio_puntos = $count_jugados > 0 ? round($promedio_puntos / $count_jugados) : 0;
                        ?>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div class="bg-blue-50 p-4 rounded-lg text-center">
                                <p class="text-3xl font-bold text-blue-600"><?= $total_veces ?></p>
                                <p class="text-sm text-gray-600">Veces que has jugado</p>
                            </div>
                            <div class="bg-green-50 p-4 rounded-lg text-center">
                                <p class="text-3xl font-bold text-green-600"><?= $count_jugados ?>/<?= count($juegos_disponibles) ?></p>
                                <p class="text-sm text-gray-600">Juegos probados</p>
                            </div>
                            <div class="bg-purple-50 p-4 rounded-lg text-center">
                                <p class="text-3xl font-bold text-purple-600"><?= $promedio_puntos ?></p>
                                <p class="text-sm text-gray-600">Puntuación promedio</p>
                            </div>
                        </div>
                    </div>
                </div>
           
            <?php
            elseif ($vista == 'estudiante_mensajes'):
                $mis_mensajes->data_seek(0);
            ?>
               
                <h2 class="text-3xl font-bold text-gray-800 mb-6">💬 Mis Mensajes</h2>
                
                <?php if ($mensajes_no_leidos > 0): ?>
                <div class="bg-yellow-100 border-l-4 border-yellow-500 p-4 mb-6 rounded-lg">
                    <p class="font-bold text-yellow-800">📬 Tienes <?= $mensajes_no_leidos ?> mensaje(s) sin leer</p>
                </div>
                <?php endif; ?>
                
                <?php if ($mis_mensajes->num_rows == 0): ?>
                    <div class="bg-blue-50 border-l-4 border-blue-400 p-8 rounded-lg text-center">
                        <div class="text-6xl mb-4">📭</div>
                        <h3 class="font-bold text-xl mb-2">No tienes mensajes</h3>
                        <p class="text-gray-600">Aquí aparecerán los comunicados y observaciones de tu tutor</p>
                    </div>
                <?php else: ?>
                
                <div class="space-y-4">
                    <?php while ($mensaje = $mis_mensajes->fetch_assoc()): 
                        $esComunicado = $mensaje['tipo'] == 'comunicado';
                        $esObservacion = $mensaje['tipo'] == 'observacion';
                        $noLeido = $esObservacion && !$mensaje['leido'];
                        
                        $colorMap = [
                            'Académica' => 'blue',
                            'Conductual' => 'yellow',
                            'Logro' => 'green',
                            'Mejora' => 'purple'
                        ];
                        $color = $esComunicado ? 'indigo' : ($colorMap[$mensaje['tipo_obs']] ?? 'gray');
                        
                        $iconMap = [
                            'Académica' => '📖',
                            'Conductual' => '⚠️',
                            'Logro' => '🏆',
                            'Mejora' => '💪'
                        ];
                        $icon = $esComunicado ? '📢' : ($iconMap[$mensaje['tipo_obs']] ?? '📝');
                    ?>
                    <div class="bg-white rounded-lg shadow-md overflow-hidden <?= $noLeido ? 'border-2 border-red-400' : '' ?>">
                        <div class="bg-gradient-to-r from-<?= $color ?>-400 to-<?= $color ?>-500 p-4 text-white flex justify-between items-start">
                            <div class="flex-1">
                                <div class="flex items-center gap-2 mb-1 flex-wrap">
                                    <span class="text-2xl"><?= $icon ?></span>
                                    <span class="text-xs font-bold uppercase">
                                        <?= $esComunicado ? 'COMUNICADO GENERAL' : 'OBSERVACIÓN PERSONAL' ?>
                                    </span>
                                    <?php if ($noLeido): ?>
                                        <span class="bg-red-500 text-white text-xs px-2 py-1 rounded-full font-bold">NUEVO</span>
                                    <?php endif; ?>
                                </div>
                                <h3 class="font-bold text-xl"><?= htmlspecialchars($mensaje['titulo']) ?></h3>
                                <?php if ($esObservacion): ?>
                                    <span class="text-xs bg-white bg-opacity-30 px-2 py-1 rounded-full mt-1 inline-block">
                                        <?= $mensaje['tipo_obs'] ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="text-right text-xs opacity-90">
                                <?= date('d/m/Y H:i', strtotime($mensaje['fecha_creacion'])) ?>
                            </div>
                        </div>
                        <div class="p-6">
                            <p class="text-gray-700 leading-relaxed whitespace-pre-line">
                                <?= nl2br(htmlspecialchars($mensaje['contenido'])) ?>
                            </p>
                            <?php if ($noLeido): ?>
                                <form method="POST" class="mt-4">
                                    <input type="hidden" name="id_observacion" value="<?= $mensaje['id'] ?>">
                                    <button type="submit" name="marcar_leido" 
                                            class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-lg text-sm font-medium">
                                        ✓ Marcar como leído
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
                <?php endif; ?>
           
            <?php
            elseif ($vista == 'estudiante_calificaciones'):
                $mis_calificaciones->data_seek(0);
                
                $suma_calif = 0;
                $count_calif = 0;
                $mis_calificaciones->data_seek(0);
                while ($c = $mis_calificaciones->fetch_assoc()) {
                    $suma_calif += $c['calificacion'];
                    $count_calif++;
                }
                $mi_promedio = $count_calif > 0 ? $suma_calif / $count_calif : 0;
            ?>
               
                <h2 class="text-3xl font-bold text-gray-800 mb-6">⭐ Mis Calificaciones</h2>
               
                <div class="bg-white p-6 rounded-lg shadow-lg mb-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-xl font-bold text-gray-700">Mi Promedio General</h3>
                            <p class="text-gray-600">Todas las materias</p>
                        </div>
                        <div class="text-center">
                            <div class="text-6xl font-bold text-purple-600"><?= number_format($mi_promedio, 1) ?></div>
                            <p class="text-sm text-gray-500">de 100</p>
                        </div>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-4 mt-4">
                        <div class="bg-gradient-to-r from-purple-500 to-pink-500 h-4 rounded-full transition-all" style="width: <?= $mi_promedio ?>%"></div>
                    </div>
                </div>
               
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <?php
                    $materias->data_seek(0);
                    while ($materia = $materias->fetch_assoc()):
                        $mis_calificaciones->data_seek(0);
                        $calif = null;
                        while ($c = $mis_calificaciones->fetch_assoc()) {
                            if ($c['id_materia'] == $materia['id_materia']) {
                                $calif = $c;
                                break;
                            }
                        }
                        $calificacion = $calif ? $calif['calificacion'] : 0;
                        $colorClass = $calificacion >= 90 ? 'green' : ($calificacion >= 80 ? 'blue' : ($calificacion >= 70 ? 'yellow' : 'red'));
                        
                        $mensaje = '';
                        if ($calificacion >= 90) $mensaje = '¡Excelente! 🌟';
                        elseif ($calificacion >= 80) $mensaje = '¡Muy bien! 👍';
                        elseif ($calificacion >= 70) $mensaje = '¡Buen trabajo! 👏';
                        elseif ($calificacion > 0) $mensaje = '¡Sigue practicando! 💪';
                        else $mensaje = 'Aún no evaluado';
                    ?>
                    <div class="bg-white border-2 border-<?= $colorClass ?>-200 p-6 rounded-lg shadow-md hover:shadow-lg transition">
                        <div class="flex justify-between items-start mb-3">
                            <div>
                                <span class="text-4xl mb-2 block"><?= $materia['icono'] ?></span>
                                <h4 class="font-bold text-lg"><?= htmlspecialchars($materia['nombre_materia']) ?></h4>
                                <p class="text-sm text-<?= $colorClass ?>-600 font-medium"><?= $mensaje ?></p>
                            </div>
                            <div class="text-right">
                                <p class="text-5xl font-bold text-<?= $colorClass ?>-600"><?= number_format($calificacion, 0) ?></p>
                                <p class="text-sm text-gray-600">de 100</p>
                            </div>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-3">
                            <div class="bg-<?= $colorClass ?>-500 h-3 rounded-full transition-all" style="width: <?= $calificacion ?>%"></div>
                        </div>
                        <?php if ($calif): ?>
                        <p class="text-xs text-gray-500 mt-2">📅 Última evaluación: <?= date('d/m/Y', strtotime($calif['fecha_evaluacion'])) ?></p>
                        <?php endif; ?>
                    </div>
                    <?php endwhile; ?>
                </div>
                
                <div class="mt-6 bg-gradient-to-r from-blue-500 to-purple-500 text-white p-6 rounded-lg shadow-lg">
                    <h3 class="text-xl font-bold mb-3">💡 Consejos para Mejorar</h3>
                    <ul class="space-y-2">
                        <li class="flex items-start gap-2">
                            <span>✨</span>
                            <span>Revisa los materiales de las materias con calificación baja</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span>🎮</span>
                            <span>Practica con los juegos interactivos</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span>📖</span>
                            <span>Dedica tiempo diario a estudiar</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span>👨‍👩‍👧</span>
                            <span>Pídele ayuda a tu tutor cuando lo necesites</span>
                        </li>
                    </ul>
                </div>
           
            <?php endif; ?>
           
        </div>
    </div>

</body>
</html>
    <?php
    exit;
}

// ============================================
// PANEL DE TUTOR
// ============================================

$mensaje = '';
$vista = isset($_GET['vista']) ? $_GET['vista'] : 'home';
$tutor_logueado = obtenerInfoTutor($conn, $_SESSION['tutor_id']);

$usuarios = obtenerUsuarios($conn, $_SESSION['tutor_id']);
$materias = obtenerMaterias($conn);
$stats = obtenerEstadisticas($conn, $_SESSION['tutor_id']);
$comunicados = obtenerComunicados($conn, $_SESSION['tutor_id']);
$observaciones = obtenerObservaciones($conn, $_SESSION['tutor_id']);

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Plataforma Educativa TEA - Tutor</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <style>
        .sidebar { min-height: 100vh; }
        .modal { display: none; position: fixed; z-index: 50; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); overflow-y: auto; }
        .modal.active { display: flex; align-items: center; justify-content: center; padding: 20px; }
        .nav-item.active { background-color: rgba(255,255,255,0.2); border-left: 4px solid white; }
    </style>
</head>
<body class="bg-gray-100">
   
    <div class="flex">
        <div class="w-64 bg-gradient-to-b from-purple-600 to-purple-800 text-white sidebar relative">
            <div class="p-4">
                <h1 class="text-2xl font-bold">Plataforma TEA</h1>
                <p class="text-sm opacity-75">Sistema Educativo</p>
            </div>
           
            <nav class="mt-8">
                <a href="?vista=home" class="nav-item <?= $vista == 'home' ? 'active' : '' ?> flex items-center gap-3 px-4 py-3 hover:bg-purple-700 transition">
                    <span>🏠</span> Inicio
                </a>
                <a href="?vista=usuarios" class="nav-item <?= $vista == 'usuarios' ? 'active' : '' ?> flex items-center gap-3 px-4 py-3 hover:bg-purple-700 transition">
                    <span>👥</span> Mis Estudiantes
                </a>
                <a href="?vista=comunicados" class="nav-item <?= $vista == 'comunicados' ? 'active' : '' ?> flex items-center gap-3 px-4 py-3 hover:bg-purple-700 transition">
                    <span>📢</span> Comunicados
                </a>
                <a href="?vista=observaciones" class="nav-item <?= $vista == 'observaciones' ? 'active' : '' ?> flex items-center gap-3 px-4 py-3 hover:bg-purple-700 transition">
                    <span>📝</span> Observaciones
                </a>
                <a href="?vista=materiales" class="nav-item <?= $vista == 'materiales' ? 'active' : '' ?> flex items-center gap-3 px-4 py-3 hover:bg-purple-700 transition">
                    <span>📚</span> Materiales TEA
                </a>
                <a href="?vista=calificaciones" class="nav-item <?= $vista == 'calificaciones' ? 'active' : '' ?> flex items-center gap-3 px-4 py-3 hover:bg-purple-700 transition">
                    <span>📊</span> Calificaciones
                </a>
                <a href="?vista=juegos" class="nav-item <?= $vista == 'juegos' ? 'active' : '' ?> flex items-center gap-3 px-4 py-3 hover:bg-purple-700 transition">
                    <span>🎮</span> Juegos
                </a>
                <a href="?vista=reportes" class="nav-item <?= $vista == 'reportes' ? 'active' : '' ?> flex items-center gap-3 px-4 py-3 hover:bg-purple-700 transition">
                    <span>📄</span> Reportes
                </a>
            </nav>
           
            <div class="absolute bottom-20 left-4 right-4">
                <div class="bg-purple-700 p-3 rounded-lg mb-4">
                    <p class="text-xs font-bold mb-1">👤 Tutor Activo</p>
                    <p class="text-xs"><?= $_SESSION['tutor_nombre'] ?></p>
                    <p class="text-xs opacity-75"><?= $_SESSION['tutor_email'] ?></p>
                    <p class="text-xs opacity-75">📞 <?= $tutor_logueado['telefono'] ?></p>
                </div>
                <form method="POST">
                    <button type="submit" name="logout" class="w-full bg-red-500 hover:bg-red-600 text-white py-2 px-4 rounded-lg text-sm font-medium transition">
                        🚪 Cerrar Sesión
                    </button>
                </form>
            </div>
           
            <div class="absolute bottom-4 left-4 right-4 bg-purple-700 p-3 rounded-lg">
                <p class="text-xs font-bold">🔒 Sesión Segura</p>
                <p class="text-xs opacity-75">ID: <?= $_SESSION['tutor_id'] ?></p>
            </div>
        </div>
       
        <div class="flex-1 p-8">
           
            <?php if ($mensaje): ?>
                <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-4 rounded">
                    <?= htmlspecialchars($mensaje) ?>
                </div>
            <?php endif; ?>
           
            <?php
            if ($vista == 'home'): ?>
               
                <div class="bg-gradient-to-r from-purple-500 to-pink-500 rounded-xl p-8 text-white mb-6">
                    <h1 class="text-4xl font-bold mb-2">¡Bienvenido, <?= htmlspecialchars(explode(' ', $_SESSION['tutor_nombre'])[0]) ?>! 🎓</h1>
                    <p class="text-lg opacity-90">Panel de control de tus estudiantes</p>
                </div>
               
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
                    <div class="bg-blue-50 p-6 rounded-lg border-2 border-blue-200">
                        <div class="text-4xl mb-2">👥</div>
                        <h3 class="font-bold text-lg">Mis Estudiantes</h3>
                        <p class="text-3xl font-bold text-blue-600"><?= $stats['total_estudiantes'] ?></p>
                    </div>
                    <div class="bg-green-50 p-6 rounded-lg border-2 border-green-200">
                        <div class="text-4xl mb-2">📚</div>
                        <h3 class="font-bold text-lg">Materias</h3>
                        <p class="text-3xl font-bold text-green-600"><?= $stats['total_materias'] ?></p>
                    </div>
                    <div class="bg-orange-50 p-6 rounded-lg border-2 border-orange-200">
                        <div class="text-4xl mb-2">📖</div>
                        <h3 class="font-bold text-lg">Materiales TEA</h3>
                        <p class="text-3xl font-bold text-orange-600"><?= $stats['total_materiales'] ?></p>
                    </div>
                    <div class="bg-purple-50 p-6 rounded-lg border-2 border-purple-200">
                        <div class="text-4xl mb-2">⭐</div>
                        <h3 class="font-bold text-lg">Promedio</h3>
                        <p class="text-3xl font-bold text-purple-600"><?= number_format($stats['promedio_general'], 1) ?></p>
                    </div>
                </div>
               
                <div class="bg-white p-6 rounded-lg shadow-md">
                    <h2 class="text-2xl font-bold mb-4">📌 Accesos Rápidos</h2>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                        <a href="?vista=usuarios" class="p-4 bg-blue-100 hover:bg-blue-200 rounded-lg text-center transition">
                            <div class="text-4xl mb-2">👥</div>
                            <span class="font-medium">Ver Estudiantes</span>
                        </a>
                        <a href="?vista=comunicados" class="p-4 bg-indigo-100 hover:bg-indigo-200 rounded-lg text-center transition">
                            <div class="text-4xl mb-2">📢</div>
                            <span class="font-medium">Comunicados</span>
                        </a>
                        <a href="?vista=observaciones" class="p-4 bg-green-100 hover:bg-green-200 rounded-lg text-center transition">
                            <div class="text-4xl mb-2">📝</div>
                            <span class="font-medium">Observaciones</span>
                        </a>
                        <a href="?vista=materiales" class="p-4 bg-orange-100 hover:bg-orange-200 rounded-lg text-center transition">
                            <div class="text-4xl mb-2">📚</div>
                            <span class="font-medium">Materiales TEA</span>
                        </a>
                    </div>
                </div>
           
            <?php
            elseif ($vista == 'usuarios'): ?>
               
                <div class="flex justify-between items-center mb-4">
                    <div>
                        <h2 class="text-3xl font-bold text-gray-800">Gestión de Mis Estudiantes</h2>
                        <p class="text-gray-600">Tutor: <?= htmlspecialchars($_SESSION['tutor_nombre']) ?></p>
                    </div>
                    <button onclick="abrirModalUsuario()" class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg">
                        ➕ Nuevo Estudiante
                    </button>
                </div>
               
                <?php if ($usuarios->num_rows == 0): ?>
                    <div class="bg-yellow-50 border-l-4 border-yellow-400 p-6 rounded-lg">
                        <div class="text-4xl mb-3">👨‍👩‍👧‍👦</div>
                        <h3 class="font-bold text-lg mb-2">No tienes estudiantes registrados</h3>
                        <p class="text-gray-600 mb-4">Comienza agregando tu primer estudiante</p>
                        <button onclick="abrirModalUsuario()" class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-2 rounded-lg">
                            ➕ Agregar Estudiante
                        </button>
                    </div>
                <?php else: ?>
                
                <div class="bg-white rounded-lg shadow-md overflow-hidden">
                    <table class="w-full">
                        <thead class="bg-blue-500 text-white">
                            <tr>
                                <th class="p-4 text-left">ID</th>
                                <th class="p-4 text-left">Nombre Completo</th>
                                <th class="p-4 text-left">Edad</th>
                                <th class="p-4 text-left">Grado</th>
                                <th class="p-4 text-left">Fecha Nacimiento</th>
                                <th class="p-4 text-left">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($usuario = $usuarios->fetch_assoc()): ?>
                            <tr class="border-b hover:bg-gray-50">
                                <td class="p-4"><?= $usuario['id_usuario'] ?></td>
                                <td class="p-4 font-medium"><?= htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellido']) ?></td>
                                <td class="p-4"><?= $usuario['edad'] ?> años</td>
                                <td class="p-4"><?= htmlspecialchars($usuario['grado_escolar']) ?></td>
                                <td class="p-4"><?= date('d/m/Y', strtotime($usuario['fecha_nacimiento'])) ?></td>
                                <td class="p-4">
                                    <button onclick='editarUsuario(<?= json_encode($usuario) ?>)' class="text-blue-500 hover:text-blue-700 mr-2" title="Editar">✏️</button>
                                    <a href="?vista=reportes&id=<?= $usuario['id_usuario'] ?>" class="text-green-500 hover:text-green-700 mr-2" title="Ver reporte">👁️</a>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('¿Eliminar este estudiante?')">
                                        <input type="hidden" name="id_usuario" value="<?= $usuario['id_usuario'] ?>">
                                        <button type="submit" name="eliminar_usuario" class="text-red-500 hover:text-red-700" title="Eliminar">🗑️</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
               
                <!-- Modal Usuario -->
                <div id="modalUsuario" class="modal">
                    <div class="bg-white rounded-lg p-6 w-full max-w-2xl">
                        <h3 class="text-2xl font-bold mb-4">Editar/Crear Estudiante</h3>
                        <form method="POST">
                            <input type="hidden" name="id_usuario" id="id_usuario">
                           
                            <div class="bg-purple-50 border-l-4 border-purple-500 p-4 mb-4">
                                <p class="font-bold text-sm">👤 Tutor Asignado:</p>
                                <p class="text-sm"><?= htmlspecialchars($_SESSION['tutor_nombre']) ?></p>
                                <p class="text-xs text-gray-600"><?= htmlspecialchars($_SESSION['tutor_email']) ?></p>
                            </div>
                           
                            <div class="grid grid-cols-2 gap-4 mb-4">
                                <div>
                                    <label class="block text-sm font-medium mb-1">Nombre *</label>
                                    <input type="text" name="nombre" id="nombre" required class="w-full border rounded-lg px-3 py-2">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium mb-1">Apellido *</label>
                                    <input type="text" name="apellido" id="apellido" required class="w-full border rounded-lg px-3 py-2">
                                </div>
                            </div>
                           
                            <div class="grid grid-cols-3 gap-4 mb-4">
                                <div>
                                    <label class="block text-sm font-medium mb-1">Fecha Nacimiento *</label>
                                    <input type="date" name="fecha_nacimiento" id="fecha_nacimiento" required class="w-full border rounded-lg px-3 py-2">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium mb-1">Edad *</label>
                                    <input type="number" name="edad" id="edad" min="5" max="12" required class="w-full border rounded-lg px-3 py-2">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium mb-1">Grado *</label>
                                    <select name="grado_escolar" id="grado_escolar" required class="w-full border rounded-lg px-3 py-2">
                                        <option>1°</option>
                                        <option>2°</option>
                                        <option>3°</option>
                                        <option>4°</option>
                                        <option>5°</option>
                                        <option>6°</option>
                                    </select>
                                </div>
                            </div>
                           
                            <div class="flex gap-3">
                                <button type="submit" name="guardar_usuario" class="flex-1 bg-green-500 hover:bg-green-600 text-white py-2 rounded-lg">💾 Guardar</button>
                                <button type="button" onclick="cerrarModalUsuario()" class="flex-1 bg-gray-300 hover:bg-gray-400 text-gray-700 py-2 rounded-lg">Cancelar</button>
                            </div>
                        </form>
                    </div>
                </div>
           
            <?php
            elseif ($vista == 'comunicados'): ?>
               
                <div class="flex justify-between items-center mb-6">
                    <div>
                        <h2 class="text-3xl font-bold text-gray-800">📢 Comunicados Generales</h2>
                        <p class="text-gray-600">Mensajes para todos tus estudiantes</p>
                    </div>
                    <button onclick="abrirModalComunicado()" class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
                        ➕ Nuevo Comunicado
                    </button>
                </div>
                
                <?php if ($comunicados->num_rows == 0): ?>
                    <div class="bg-blue-50 border-l-4 border-blue-400 p-8 rounded-lg text-center">
                        <div class="text-6xl mb-4">📢</div>
                        <h3 class="font-bold text-xl mb-2">No hay comunicados publicados</h3>
                        <p class="text-gray-600 mb-4">Crea tu primer comunicado para informar a tus estudiantes</p>
                        <button onclick="abrirModalComunicado()" class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium">
                            ➕ Crear Comunicado
                        </button>
                    </div>
                <?php else: ?>
                
                <div class="grid grid-cols-1 gap-4">
                    <?php while ($com = $comunicados->fetch_assoc()): ?>
                    <div class="bg-white rounded-lg shadow-md overflow-hidden">
                        <div class="bg-gradient-to-r from-indigo-500 to-purple-500 p-4 text-white flex justify-between items-start">
                            <div class="flex-1">
                                <div class="flex items-center gap-2 mb-2">
                                    <span class="text-2xl">📢</span>
                                    <span class="text-xs font-bold uppercase">COMUNICADO GENERAL</span>
                                </div>
                                <h3 class="font-bold text-xl"><?= htmlspecialchars($com['titulo']) ?></h3>
                            </div>
                            <div class="text-right text-xs">
                                <?= date('d/m/Y H:i', strtotime($com['fecha_creacion'])) ?>
                            </div>
                        </div>
                        <div class="p-6">
                            <p class="text-gray-700 leading-relaxed whitespace-pre-line mb-4">
                                <?= nl2br(htmlspecialchars($com['mensaje'])) ?>
                            </p>
                            <div class="flex justify-end gap-2">
                                <form method="POST" style="display:inline;" onsubmit="return confirm('¿Eliminar este comunicado?')">
                                    <input type="hidden" name="id_comunicado" value="<?= $com['id_comunicado'] ?>">
                                    <button type="submit" name="eliminar_comunicado" class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg text-sm">
                                        🗑️ Eliminar
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
                <?php endif; ?>
                
                <!-- Modal Nuevo Comunicado -->
                <div id="modalComunicado" class="modal">
                    <div class="bg-white rounded-lg p-6 w-full max-w-2xl">
                        <h3 class="text-2xl font-bold mb-4">📢 Nuevo Comunicado General</h3>
                        <form method="POST">
                            <div class="mb-4">
                                <label class="block text-sm font-medium mb-2">Título del Comunicado *</label>
                                <input type="text" name="titulo_comunicado" required maxlength="200"
                                       placeholder="Ej: Recordatorio de actividades"
                                       class="w-full border rounded-lg px-4 py-2">
                            </div>
                            
                            <div class="mb-4">
                                <label class="block text-sm font-medium mb-2">Mensaje *</label>
                                <textarea name="mensaje_comunicado" required rows="6"
                                          placeholder="Escribe aquí el mensaje que verán todos tus estudiantes..."
                                          class="w-full border rounded-lg px-4 py-2"></textarea>
                                <p class="text-xs text-gray-500 mt-1">Este mensaje será visible para todos tus estudiantes</p>
                            </div>
                            
                            <div class="flex gap-3">
                                <button type="submit" name="guardar_comunicado" class="flex-1 bg-blue-500 hover:bg-blue-600 text-white py-3 rounded-lg font-medium">
                                    📤 Publicar Comunicado
                                </button>
                                <button type="button" onclick="cerrarModalComunicado()" class="flex-1 bg-gray-300 hover:bg-gray-400 text-gray-700 py-3 rounded-lg font-medium">
                                    Cancelar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
           
            <?php
            elseif ($vista == 'observaciones'): 
                $usuarios->data_seek(0);
            ?>
               
                <div class="flex justify-between items-center mb-6">
                    <div>
                        <h2 class="text-3xl font-bold text-gray-800">📝 Observaciones Individuales</h2>
                        <p class="text-gray-600">Mensajes personalizados para cada estudiante</p>
                    </div>
                    <button onclick="abrirModalObservacion()" class="bg-green-500 hover:bg-green-600 text-white px-6 py-3 rounded-lg font-medium">
                        ➕ Nueva Observación
                    </button>
                </div>
                
                <?php if ($observaciones->num_rows == 0): ?>
                    <div class="bg-green-50 border-l-4 border-green-400 p-8 rounded-lg text-center">
                        <div class="text-6xl mb-4">📝</div>
                        <h3 class="font-bold text-xl mb-2">No hay observaciones registradas</h3>
                        <p class="text-gray-600 mb-4">Crea observaciones personalizadas para tus estudiantes</p>
                        <button onclick="abrirModalObservacion()" class="bg-green-500 hover:bg-green-600 text-white px-6 py-3 rounded-lg font-medium">
                            ➕ Crear Observación
                        </button>
                    </div>
                <?php else: ?>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <?php while ($obs = $observaciones->fetch_assoc()): 
                        $colorMap = [
                            'Académica' => 'blue',
                            'Conductual' => 'yellow',
                            'Logro' => 'green',
                            'Mejora' => 'purple'
                        ];
                        $color = $colorMap[$obs['tipo']] ?? 'gray';
                        
                        $iconMap = [
                            'Académica' => '📖',
                            'Conductual' => '⚠️',
                            'Logro' => '🏆',
                            'Mejora' => '💪'
                        ];
                        $icon = $iconMap[$obs['tipo']] ?? '📝';
                    ?>
                    <div class="bg-white rounded-lg shadow-md overflow-hidden">
                        <div class="bg-gradient-to-r from-<?= $color ?>-400 to-<?= $color ?>-500 p-4 text-white">
                            <div class="flex items-center gap-2 mb-2">
                                <span class="text-2xl"><?= $icon ?></span>
                                <span class="text-xs font-bold uppercase"><?= $obs['tipo'] ?></span>
                                <?php if (!$obs['leido']): ?>
                                    <span class="bg-red-500 text-white text-xs px-2 py-1 rounded-full font-bold">NO LEÍDO</span>
                                <?php endif; ?>
                            </div>
                            <h3 class="font-bold text-lg"><?= htmlspecialchars($obs['titulo']) ?></h3>
                            <p class="text-sm opacity-90">Para: <?= htmlspecialchars($obs['nombre'] . ' ' . $obs['apellido']) ?></p>
                            <p class="text-xs opacity-75 mt-1"><?= date('d/m/Y H:i', strtotime($obs['fecha_creacion'])) ?></p>
                        </div>
                        <div class="p-4">
                            <p class="text-gray-700 text-sm leading-relaxed whitespace-pre-line mb-3">
                                <?= nl2br(htmlspecialchars($obs['observacion'])) ?>
                            </p>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('¿Eliminar esta observación?')">
                                <input type="hidden" name="id_observacion" value="<?= $obs['id_observacion'] ?>">
                                <button type="submit" name="eliminar_observacion" class="bg-red-500 hover:bg-red-600 text-white px-3 py-1 rounded text-sm">
                                    🗑️ Eliminar
                                </button>
                            </form>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
                <?php endif; ?>
                
                <!-- Modal Nueva Observación -->
                <div id="modalObservacion" class="modal">
                    <div class="bg-white rounded-lg p-6 w-full max-w-2xl">
                        <h3 class="text-2xl font-bold mb-4">📝 Nueva Observación Individual</h3>
                        <form method="POST">
                            <div class="mb-4">
                                <label class="block text-sm font-medium mb-2">Seleccionar Estudiante *</label>
                                <select name="id_usuario_obs" required class="w-full border rounded-lg px-4 py-2">
                                    <option value="">-- Selecciona un estudiante --</option>
                                    <?php 
                                    $usuarios->data_seek(0);
                                    while ($user = $usuarios->fetch_assoc()): ?>
                                        <option value="<?= $user['id_usuario'] ?>">
                                            <?= htmlspecialchars($user['nombre'] . ' ' . $user['apellido']) ?> - <?= $user['grado_escolar'] ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            
                            <div class="mb-4">
                                <label class="block text-sm font-medium mb-2">Tipo de Observación *</label>
                                <select name="tipo_observacion" required class="w-full border rounded-lg px-4 py-2">
                                    <option value="Académica">📖 Académica</option>
                                    <option value="Conductual">⚠️ Conductual</option>
                                    <option value="Logro">🏆 Logro</option>
                                    <option value="Mejora">💪 Área de Mejora</option>
                                </select>
                            </div>
                            
                            <div class="mb-4">
                                <label class="block text-sm font-medium mb-2">Título *</label>
                                <input type="text" name="titulo_observacion" required maxlength="200"
                                       placeholder="Ej: Excelente participación en clase"
                                       class="w-full border rounded-lg px-4 py-2">
                            </div>
                            
                            <div class="mb-4">
                                <label class="block text-sm font-medium mb-2">Observación *</label>
                                <textarea name="texto_observacion" required rows="5"
                                          placeholder="Describe la observación para el estudiante..."
                                          class="w-full border rounded-lg px-4 py-2"></textarea>
                            </div>
                            
                            <div class="flex gap-3">
                                <button type="submit" name="guardar_observacion" class="flex-1 bg-green-500 hover:bg-green-600 text-white py-3 rounded-lg font-medium">
                                    💾 Guardar Observación
                                </button>
                                <button type="button" onclick="cerrarModalObservacion()" class="flex-1 bg-gray-300 hover:bg-gray-400 text-gray-700 py-3 rounded-lg font-medium">
                                    Cancelar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
           
            <?php
            elseif ($vista == 'materiales'):
                $filtro = $_GET['filtro'] ?? 'todas';
                $grado_filtro = $_GET['grado'] ?? 'todos';
                $buscar = $_GET['buscar'] ?? '';
                $materiales_result = obtenerMaterialesTEA($conn, $grado_filtro == 'todos' ? null : $grado_filtro, $filtro, $buscar);
            ?>
               
                <h2 class="text-3xl font-bold text-gray-800 mb-6">📚 Biblioteca de Materiales Adaptados TEA</h2>
               
                <div class="bg-gradient-to-r from-blue-500 to-purple-600 text-white p-6 rounded-lg mb-6 shadow-lg">
                    <h3 class="text-2xl font-bold mb-2">✨ Materiales Especializados para TEA</h3>
                    <p class="opacity-90">Contenidos educativos diseñados específicamente para estudiantes con Trastorno del Espectro Autista, organizados por grado y nivel de complejidad</p>
                </div>
                
                <div class="bg-white p-4 rounded-lg shadow-md mb-6">
                    <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <input type="hidden" name="vista" value="materiales">
                        <input type="text" name="buscar" value="<?= htmlspecialchars($buscar) ?>" placeholder="Buscar materiales..." class="border rounded-lg px-4 py-2">
                        
                        <select name="grado" class="border rounded-lg px-4 py-2">
                            <option value="todos">Todos los grados</option>
                            <option value="1°" <?= $grado_filtro == '1°' ? 'selected' : '' ?>>1° Grado</option>
                            <option value="2°" <?= $grado_filtro == '2°' ? 'selected' : '' ?>>2° Grado</option>
                            <option value="3°" <?= $grado_filtro == '3°' ? 'selected' : '' ?>>3° Grado</option>
                            <option value="4°" <?= $grado_filtro == '4°' ? 'selected' : '' ?>>4° Grado</option>
                            <option value="5°" <?= $grado_filtro == '5°' ? 'selected' : '' ?>>5° Grado</option>
                            <option value="6°" <?= $grado_filtro == '6°' ? 'selected' : '' ?>>6° Grado</option>
                        </select>
                        
                        <select name="filtro" class="border rounded-lg px-4 py-2">
                            <option value="todas">Todas las materias</option>
                            <?php
                            $materias->data_seek(0);
                            while ($materia = $materias->fetch_assoc()): ?>
                                <option value="<?= $materia['id_materia'] ?>" <?= $filtro == $materia['id_materia'] ? 'selected' : '' ?>>
                                    <?= $materia['icono'] . ' ' . $materia['nombre_materia'] ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                        
                        <button type="submit" class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-2 rounded-lg">🔍 Buscar</button>
                    </form>
                </div>
               
                <?php if ($materiales_result->num_rows == 0): ?>
                    <div class="bg-yellow-50 border-l-4 border-yellow-400 p-6 rounded-lg">
                        <h3 class="font-bold text-lg mb-2">😕 No se encontraron materiales</h3>
                        <p class="text-gray-600">Intenta con otra búsqueda o categoría</p>
                    </div>
                <?php else: ?>
                
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                    <?php while ($material = $materiales_result->fetch_assoc()):
                        $colorMap = ['Básico' => 'green', 'Básico-Intermedio' => 'blue', 'Intermedio' => 'yellow', 'Intermedio-Avanzado' => 'orange', 'Avanzado' => 'red', 'Avanzado-Superior' => 'purple'];
                        $color = $colorMap[$material['nivel']] ?? 'gray';
                    ?>
                    <div class="bg-white rounded-lg shadow-md hover:shadow-xl transition overflow-hidden">
                        <div class="bg-gradient-to-r from-<?= $color ?>-400 to-<?= $color ?>-500 p-6 text-white">
                            <div class="flex justify-between items-start mb-3">
                                <div class="text-4xl"><?= $material['icono'] ?></div>
                                <div class="text-right">
                                    <span class="bg-white bg-opacity-30 px-2 py-1 rounded-full text-xs font-bold block mb-1">
                                        📖 <?= $material['grado_objetivo'] ?>
                                    </span>
                                    <span class="bg-green-400 bg-opacity-90 px-2 py-1 rounded-full text-xs font-bold block">
                                        ✨ TEA
                                    </span>
                                </div>
                            </div>
                            <h3 class="font-bold text-xl mb-2"><?= htmlspecialchars($material['titulo']) ?></h3>
                            <p class="text-sm opacity-90"><?= htmlspecialchars($material['nombre_materia']) ?></p>
                        </div>
                        <div class="p-4">
                            <p class="text-gray-600 text-sm mb-3"><?= htmlspecialchars($material['descripcion']) ?></p>
                            <div class="flex gap-2 mb-3 flex-wrap">
                                <span class="text-xs bg-<?= $color ?>-100 text-<?= $color ?>-700 px-2 py-1 rounded-full font-medium"><?= $material['tipo'] ?></span>
                                <span class="text-xs bg-purple-100 text-purple-700 px-2 py-1 rounded-full font-medium">🎯 <?= $material['nivel'] ?></span>
                                <span class="text-xs bg-gray-100 text-gray-700 px-2 py-1 rounded-full font-medium">⏱️ <?= $material['duracion'] ?></span>
                            </div>
                            <button onclick="verMaterial(<?= $material['id_material'] ?>)" class="w-full bg-<?= $color ?>-500 hover:bg-<?= $color ?>-600 text-white py-2 rounded-lg font-bold">
                                👁️ Ver Contenido
                            </button>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
                
                <div class="bg-white p-6 rounded-lg shadow-lg">
                    <h3 class="text-xl font-bold mb-4 text-gray-800">💡 Características de los Materiales TEA</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="flex items-start gap-3 p-4 bg-blue-50 rounded-lg">
                            <span class="text-3xl">📋</span>
                            <div>
                                <h4 class="font-bold text-blue-800 mb-1">Estructura Clara</h4>
                                <p class="text-sm text-gray-700">Contenido organizado en pasos secuenciales y numerados</p>
                            </div>
                        </div>
                        <div class="flex items-start gap-3 p-4 bg-green-50 rounded-lg">
                            <span class="text-3xl">👁️</span>
                            <div>
                                <h4 class="font-bold text-green-800 mb-1">Apoyos Visuales</h4>
                                <p class="text-sm text-gray-700">Uso de pictogramas, colores y organizadores gráficos</p>
                            </div>
                        </div>
                        <div class="flex items-start gap-3 p-4 bg-purple-50 rounded-lg">
                            <span class="text-3xl">🔄</span>
                            <div>
                                <h4 class="font-bold text-purple-800 mb-1">Repetición Estructurada</h4>
                                <p class="text-sm text-gray-700">Patrones consistentes que facilitan el aprendizaje</p>
                            </div>
                        </div>
                        <div class="flex items-start gap-3 p-4 bg-orange-50 rounded-lg">
                            <span class="text-3xl">🎯</span>
                            <div>
                                <h4 class="font-bold text-orange-800 mb-1">Adaptado por Nivel</h4>
                                <p class="text-sm text-gray-700">Complejidad progresiva según grado escolar</p>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
           
            <?php
            elseif ($vista == 'calificaciones'):
                echo '<div class="text-center p-8"><p class="text-2xl">📊 Vista de Calificaciones por Materia</p><p class="text-gray-600 mt-2">Próximamente disponible</p></div>';
            elseif ($vista == 'juegos'):
                $usuarios->data_seek(0);
            ?>
                <h2 class="text-3xl font-bold text-gray-800 mb-6">🎮 Estadísticas de Juegos</h2>
                
                <div class="bg-gradient-to-r from-purple-500 to-pink-500 text-white p-6 rounded-lg mb-6 shadow-lg">
                    <h3 class="text-2xl font-bold mb-2">Progreso de tus Estudiantes en Juegos</h3>
                    <p class="opacity-90">Monitorea el desempeño y las calificaciones de los juegos educativos</p>
                </div>
                
                <?php if ($usuarios->num_rows == 0): ?>
                    <div class="bg-yellow-50 border-l-4 border-yellow-400 p-6 rounded-lg">
                        <p class="text-gray-700">No tienes estudiantes registrados para ver estadísticas</p>
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 gap-4">
                        <?php 
                        $usuarios->data_seek(0);
                        while ($est = $usuarios->fetch_assoc()): 
                            $juegos_est = obtenerCalificacionesJuego($conn, $est['id_usuario']);
                            $total_juegos = $juegos_est->num_rows;
                            $suma_puntos = 0;
                            $juegos_est->data_seek(0);
                            while ($j = $juegos_est->fetch_assoc()) {
                                $suma_puntos += $j['puntuacion'];
                            }
                            $promedio = $total_juegos > 0 ? round($suma_puntos / $total_juegos) : 0;
                        ?>
                        <div class="bg-white rounded-lg shadow-md p-6">
                            <div class="flex justify-between items-start mb-4">
                                <div>
                                    <h3 class="text-xl font-bold"><?= htmlspecialchars($est['nombre'] . ' ' . $est['apellido']) ?></h3>
                                    <p class="text-sm text-gray-600"><?= $est['grado_escolar'] ?> - <?= $est['edad'] ?> años</p>
                                </div>
                                <div class="text-right">
                                    <p class="text-3xl font-bold text-purple-600"><?= $promedio ?></p>
                                    <p class="text-xs text-gray-500">Puntuación promedio</p>
                                </div>
                            </div>
                            
                            <div class="bg-gray-100 p-4 rounded-lg">
                                <p class="text-sm font-medium mb-2">Juegos jugados: <?= $total_juegos ?></p>
                                <?php if ($total_juegos > 0): ?>
                                    <div class="space-y-2">
                                        <?php 
                                        $juegos_est->data_seek(0);
                                        while ($juego = $juegos_est->fetch_assoc()): 
                                        ?>
                                        <div class="flex justify-between items-center text-sm">
                                            <span><?= htmlspecialchars($juego['nombre_juego']) ?></span>
                                            <span class="font-bold text-blue-600"><?= $juego['puntuacion'] ?> pts</span>
                                        </div>
                                        <?php endwhile; ?>
                                    </div>
                                <?php else: ?>
                                    <p class="text-sm text-gray-500">Aún no ha jugado ningún juego</p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                <?php endif; ?>
                
            <?php
            elseif ($vista == 'reportes'):
                $id_estudiante = $_GET['id'] ?? null;
                if ($id_estudiante) {
                    $info_est = obtenerInfoEstudiante($conn, $id_estudiante);
                    if ($info_est && $info_est['id_tutor'] == $_SESSION['tutor_id']) {
                        $calif_est = obtenerCalificacionesUsuario($conn, $id_estudiante);
                        $juegos_est = obtenerCalificacionesJuego($conn, $id_estudiante);
            ?>
                        <h2 class="text-3xl font-bold text-gray-800 mb-6">📄 Reporte de <?= htmlspecialchars($info_est['nombre'] . ' ' . $info_est['apellido']) ?></h2>
                        
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                            <div class="bg-blue-50 p-6 rounded-lg">
                                <p class="text-sm text-gray-600">Edad</p>
                                <p class="text-3xl font-bold text-blue-600"><?= $info_est['edad'] ?> años</p>
                            </div>
                            <div class="bg-green-50 p-6 rounded-lg">
                                <p class="text-sm text-gray-600">Grado Escolar</p>
                                <p class="text-3xl font-bold text-green-600"><?= $info_est['grado_escolar'] ?></p>
                            </div>
                            <div class="bg-purple-50 p-6 rounded-lg">
                                <p class="text-sm text-gray-600">Fecha de Nacimiento</p>
                                <p class="text-xl font-bold text-purple-600"><?= date('d/m/Y', strtotime($info_est['fecha_nacimiento'])) ?></p>
                            </div>
                        </div>
                        
                        <div class="bg-white p-6 rounded-lg shadow-md mb-6">
                            <h3 class="text-xl font-bold mb-4">📊 Calificaciones por Materia</h3>
                            <?php if ($calif_est->num_rows > 0): ?>
                                <div class="space-y-3">
                                    <?php while ($cal = $calif_est->fetch_assoc()): ?>
                                    <div class="flex justify-between items-center p-3 bg-gray-50 rounded">
                                        <span class="font-medium"><?= $cal['icono'] ?> <?= $cal['nombre_materia'] ?></span>
                                        <span class="text-2xl font-bold text-purple-600"><?= $cal['calificacion'] ?></span>
                                    </div>
                                    <?php endwhile; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-gray-500">No hay calificaciones registradas</p>
                            <?php endif; ?>
                        </div>
                        
                        <div class="bg-white p-6 rounded-lg shadow-md">
                            <h3 class="text-xl font-bold mb-4">🎮 Desempeño en Juegos</h3>
                            <?php if ($juegos_est->num_rows > 0): ?>
                                <div class="space-y-3">
                                    <?php while ($jue = $juegos_est->fetch_assoc()): ?>
                                    <div class="flex justify-between items-center p-3 bg-gray-50 rounded">
                                        <div>
                                            <span class="font-medium"><?= $jue['nombre_juego'] ?></span>
                                            <p class="text-xs text-gray-500"><?= date('d/m/Y', strtotime($jue['fecha_juego'])) ?></p>
                                        </div>
                                        <span class="text-2xl font-bold text-green-600"><?= $jue['puntuacion'] ?> pts</span>
                                    </div>
                                    <?php endwhile; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-gray-500">No ha jugado juegos aún</p>
                            <?php endif; ?>
                        </div>
            <?php
                    } else {
                        echo '<div class="bg-red-100 border-l-4 border-red-500 p-4 rounded"><p class="text-red-700">No tienes permiso para ver este estudiante</p></div>';
                    }
                } else {
                    echo '<div class="text-center p-8"><p class="text-2xl">📄 Vista de Reportes</p><p class="text-gray-600 mt-2">Selecciona un estudiante desde la lista</p></div>';
                }
            endif; ?>
           
        </div>
    </div>
   
    <script>
        // Modales Usuario
        function abrirModalUsuario() {
            document.getElementById('modalUsuario').classList.add('active');
            document.getElementById('id_usuario').value = '';
            document.getElementById('nombre').value = '';
            document.getElementById('apellido').value = '';
            document.getElementById('fecha_nacimiento').value = '';
            document.getElementById('edad').value = '';
            document.getElementById('grado_escolar').value = '1°';
        }
       
        function cerrarModalUsuario() {
            document.getElementById('modalUsuario').classList.remove('active');
        }
       
        function editarUsuario(usuario) {
            document.getElementById('modalUsuario').classList.add('active');
            document.getElementById('id_usuario').value = usuario.id_usuario;
            document.getElementById('nombre').value = usuario.nombre;
            document.getElementById('apellido').value = usuario.apellido;
            document.getElementById('fecha_nacimiento').value = usuario.fecha_nacimiento;
            document.getElementById('edad').value = usuario.edad;
            document.getElementById('grado_escolar').value = usuario.grado_escolar;
        }
        
        // Modales Comunicados
        function abrirModalComunicado() {
            document.getElementById('modalComunicado').classList.add('active');
        }
        function cerrarModalComunicado() {
            document.getElementById('modalComunicado').classList.remove('active');
        }
        
        // Modales Observaciones
        function abrirModalObservacion() {
            document.getElementById('modalObservacion').classList.add('active');
        }
        function cerrarModalObservacion() {
            document.getElementById('modalObservacion').classList.remove('active');
        }
        
        // Ver material
        function verMaterial(id) {
            alert('Material ID: ' + id + '\n\nEsta funcionalidad abrirá el material en detalle.\nPor ahora, los estudiantes pueden verlo desde su panel.');
        }
        
        // Cerrar modal al hacer clic fuera
        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    this.classList.remove('active');
                }
            });
        });
    </script>
</body>
</html>

<?php $conn->close(); ?>