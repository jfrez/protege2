<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!defined('APP_VERSION')) {
    define('APP_VERSION', '1.0.3');
}

// CSRF token handling
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function get_csrf_token() {
    return $_SESSION['csrf'] ?? '';
}

function verify_csrf_token($token) {
    if (!isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        return false;
    }
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return true;
}

function csrf_input() {
    echo '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(get_csrf_token()) . '">';
}

// Enforce password change when required
if (isset($_SESSION['userid']) && !empty($_SESSION['must_change_password'])
    && !in_array(basename($_SERVER['PHP_SELF']), ['change_password.php', 'logout.php'])) {
    header('Location: change_password.php');
    exit();
}
error_reporting(E_ALL);
ini_set('display_errors', 1);

$dbName = getenv('DB_NAME') ?: 'protege';
$connectionOptions = [
    "Uid" => getenv('DB_USER') ?: 'sa',
    "PWD" => getenv('DB_PASSWORD') ?: 'YourStrong@Passw0rd',
    "CharacterSet" => 'UTF-8',
    "Encrypt" => 1,
    "TrustServerCertificate" => 1
];

// Try DB_HOST first; if it fails, fallback to 'db' immediately (no retries, no pauses)
$primaryServer = getenv('DB_HOST') ?: null;
$fallbackServer = 'db';
$serverName = $fallbackServer;
$conn = false;

if ($primaryServer !== null && $primaryServer !== $fallbackServer) {
    $conn = sqlsrv_connect($primaryServer, $connectionOptions);
    if ($conn !== false) {
        $serverName = $primaryServer;
    }
}

if ($conn === false) {
    $conn = sqlsrv_connect($fallbackServer, $connectionOptions);
}

if ($conn === false) {
    die(print_r(sqlsrv_errors(), true));
}

// Ensure the requested database exists
sqlsrv_query($conn, "IF DB_ID(N'$dbName') IS NULL EXEC('CREATE DATABASE [$dbName]');");
sqlsrv_close($conn);

// Reconnect targeting the desired database (single attempt, no retry loop)
$connectionOptions['Database'] = $dbName;
$conn = sqlsrv_connect($serverName, $connectionOptions);
if ($conn === false) {
    die(print_r(sqlsrv_errors(), true));
}
$schemaQueries = [
    // Create users table if it doesn't exist
    "IF OBJECT_ID(N'users', N'U') IS NULL BEGIN CREATE TABLE users (" .
        " userid INT IDENTITY PRIMARY KEY," .
        " name NVARCHAR(100)," .
        " last_name NVARCHAR(100)," .
        " email NVARCHAR(255) UNIQUE NOT NULL," .
        " password NVARCHAR(255) NOT NULL," .
        " token_hash NVARCHAR(64)," .
        " token_expires_at DATETIME," .
        " token_used BIT DEFAULT 0" .
    "); END",

    // Ensure role column is available
    "IF COL_LENGTH('users', 'role') IS NULL BEGIN ALTER TABLE users ADD role NVARCHAR(20) NOT NULL DEFAULT 'user'; END",

    // Ensure token columns exist and legacy token column removed
    "IF COL_LENGTH('users', 'token_hash') IS NULL BEGIN ALTER TABLE users ADD token_hash NVARCHAR(64); END",
    "IF COL_LENGTH('users', 'token_expires_at') IS NULL BEGIN ALTER TABLE users ADD token_expires_at DATETIME; END",
    "IF COL_LENGTH('users', 'token_used') IS NULL BEGIN ALTER TABLE users ADD token_used BIT DEFAULT 0; END",
    "IF COL_LENGTH('users', 'token') IS NOT NULL BEGIN ALTER TABLE users DROP COLUMN token; END",

    // Ensure must_change_password column exists
    "IF COL_LENGTH('users', 'must_change_password') IS NULL BEGIN ALTER TABLE users ADD must_change_password BIT NOT NULL DEFAULT 0; END",

    // Create people table if it doesn't exist
    "IF OBJECT_ID(N'people', N'U') IS NULL BEGIN CREATE TABLE people (" .
        " id INT IDENTITY PRIMARY KEY," .
        " name NVARCHAR(100)," .
        " address NVARCHAR(255)," .
        " age INT," .
        " last_name NVARCHAR(100)," .
        " last_name2 NVARCHAR(100)," .
        " middle_name NVARCHAR(100)," .
        " rut NVARCHAR(50)" .
    "); END",

    // Create assessments table if it doesn't exist
    "IF OBJECT_ID(N'assessments', N'U') IS NULL BEGIN CREATE TABLE assessments (" .
        " id INT IDENTITY PRIMARY KEY," .
        " input NVARCHAR(MAX)," .
        " result NVARCHAR(255)," .
        " personid INT," .
        " userid INT," .
        " FOREIGN KEY (personid) REFERENCES people(id)," .
        " FOREIGN KEY (userid) REFERENCES users(userid)" .
    "); END",

    // Create evaluacion table if it doesn't exist
    // Ensure evaluacion table exists under dbo schema
    "IF OBJECT_ID(N'dbo.evaluacion', N'U') IS NULL BEGIN CREATE TABLE dbo.evaluacion (" .
        " id INT IDENTITY PRIMARY KEY," .
        " nombre NVARCHAR(255)," .
        " rut NVARCHAR(50)," .
        " fecha_nacimiento DATE," .
        " edad INT," .
        " escolaridad NVARCHAR(255)," .
        " region NVARCHAR(255)," .
        " localidad NVARCHAR(255)," .
        " zona NVARCHAR(255)," .
        " sexo NVARCHAR(50)," .
        " diversidad NVARCHAR(50)," .
        " diversidad_cual NVARCHAR(255)," .
        " nacionalidad NVARCHAR(255)," .
        " pais_origen NVARCHAR(255)," .
        " situacion_migratoria NVARCHAR(255)," .
        " pueblo NVARCHAR(255)," .
        " pueblo_cual NVARCHAR(255)," .
        " convivencia NVARCHAR(255)," .
        " maltrato NVARCHAR(255)," .
        " otro_maltrato NVARCHAR(255)," .
        " relacion_perpetrador NVARCHAR(255)," .
        " otro_relacion NVARCHAR(255)," .
        " fuente NVARCHAR(255)," .
        " evaluador NVARCHAR(255)," .
        " profesion NVARCHAR(255)," .
        " centro NVARCHAR(255)," .
        " fecha_evaluacion DATE," .
        " user_id INT," .
        " token NVARCHAR(64)," .
        " login_method NVARCHAR(20)," .
        " valoracion_global NVARCHAR(255)," .
        " comentarios NVARCHAR(MAX)," .
        " obs_caracterizacion NVARCHAR(MAX)," .
        " obs_variables_extra NVARCHAR(MAX)," .
        " CONSTRAINT FK_evaluacion_users FOREIGN KEY (user_id) REFERENCES dbo.users(userid)" .
    "); END",

    // Create factores_individuales table if it doesn't exist
    "IF OBJECT_ID(N'dbo.factores_individuales', N'U') IS NULL BEGIN CREATE TABLE dbo.factores_individuales (" .
        " id INT IDENTITY PRIMARY KEY," .
        " evaluacion_id INT NOT NULL," .
        " enfermedades_cronicas_discapacidad NVARCHAR(1)," .
        " alteraciones_graves_comportamiento NVARCHAR(1)," .
        " desvinculacion_ausentismo_escolar NVARCHAR(1)," .
        " denuncias_ingresos_maltrato_previo NVARCHAR(1)," .
        " terapia_nna NVARCHAR(1)," .
        " CONSTRAINT FK_factores_individuales_evaluacion FOREIGN KEY (evaluacion_id) REFERENCES dbo.evaluacion(id)" .
    "); END",

    // Create factores_familiares table if it doesn't exist
    "IF OBJECT_ID(N'dbo.factores_familiares', N'U') IS NULL BEGIN CREATE TABLE dbo.factores_familiares (" .
        " id INT IDENTITY PRIMARY KEY," .
        " evaluacion_id INT NOT NULL," .
        " problemas_salud_mental_cuidadores NVARCHAR(1)," .
        " consumo_problematico_cuidadores NVARCHAR(1)," .
        " violencia_pareja NVARCHAR(1)," .
        " historia_maltrato_cuidadores NVARCHAR(1)," .
        " antecedentes_penales_cuidadores NVARCHAR(1)," .
        " dificultades_soporte_social NVARCHAR(1)," .
        " estres_supervivencia NVARCHAR(1)," .
        " deficiencia_habilidades_cuidado NVARCHAR(1)," .
        " actitudes_negativas_nna NVARCHAR(1)," .
        " atencion_prenatal_retrasada_ausente NVARCHAR(1)," .
        " inestabilidad_cuidados NVARCHAR(1)," .
        " ideacion_suicida_cuidadores NVARCHAR(1)," .
        " actitudes_negativas_intervencion NVARCHAR(1)," .
        " compromiso_colaborativo NVARCHAR(1)," .
        " extrema_minimizacion_negacion_maltrato NVARCHAR(1)," .
        " terapia_cuidadores NVARCHAR(1)," .
        " reunificaciones_fallidas NVARCHAR(1)," .
        " CONSTRAINT FK_factores_familiares_evaluacion FOREIGN KEY (evaluacion_id) REFERENCES dbo.evaluacion(id)" .
    "); END"
,
    // Create factores_contextuales table if it doesn't exist
    "IF OBJECT_ID(N'dbo.factores_contextuales', N'U') IS NULL BEGIN CREATE TABLE dbo.factores_contextuales (" .
        " id INT IDENTITY PRIMARY KEY," .
        " evaluacion_id INT NOT NULL," .
        " historia_maltrato_perpetrador NVARCHAR(1)," .
        " presencia_pares_confianza_nna NVARCHAR(1)," .
        " involucramiento_previo_servicio_proteccion NVARCHAR(1)," .
        " CONSTRAINT FK_factores_contextuales_evaluacion FOREIGN KEY (evaluacion_id) REFERENCES dbo.evaluacion(id)" .
    "); END"
];

foreach ($schemaQueries as $query) {
    $stmt = sqlsrv_query($conn, $query);
    if ($stmt === false) {
        die(print_r(sqlsrv_errors(), true));
    }
    sqlsrv_free_stmt($stmt);
}

$adminEmail = 'admin@example.com';
$adminPassword = password_hash('adminadmin', PASSWORD_BCRYPT);
$resetAdminPassword = filter_var(getenv('RESET_ADMIN_PASSWORD') ?: false, FILTER_VALIDATE_BOOLEAN);

$checkStmt = sqlsrv_query($conn, "SELECT userid, role FROM users WHERE email = ?", [$adminEmail]);
if ($checkStmt === false) {
    die(print_r(sqlsrv_errors(), true));
}

if ($row = sqlsrv_fetch_array($checkStmt, SQLSRV_FETCH_ASSOC)) {
    if ($resetAdminPassword) {
        $updateStmt = sqlsrv_query(
            $conn,
            "UPDATE users SET password = ?, role = 'admin' WHERE userid = ?",
            [$adminPassword, $row['userid']]
        );
        if ($updateStmt === false) {
            die(print_r(sqlsrv_errors(), true));
        }
        sqlsrv_free_stmt($updateStmt);
    } elseif ($row['role'] !== 'admin') {
        $updateRoleStmt = sqlsrv_query(
            $conn,
            "UPDATE users SET role = 'admin' WHERE userid = ?",
            [$row['userid']]
        );
        if ($updateRoleStmt === false) {
            die(print_r(sqlsrv_errors(), true));
        }
        sqlsrv_free_stmt($updateRoleStmt);
    }
} else {
    $insertStmt = sqlsrv_query($conn, "INSERT INTO users (name, last_name, email, password, role) VALUES (?, ?, ?, ?, 'admin')", ['Admin', 'User', $adminEmail, $adminPassword]);
    if ($insertStmt === false) {
        die(print_r(sqlsrv_errors(), true));
    }
    sqlsrv_free_stmt($insertStmt);
}
sqlsrv_free_stmt($checkStmt);

$error = '';
if (isset($_SESSION['email'])) {
    $user_email = $_SESSION['email'];
    $userid = $_SESSION['userid'];
}
?>
