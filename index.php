<?php
/* ============================================================================
 *  TELOTENGO · DELIVERY DE MANDADOS Y COMPRAS POR ENCARGO
 *  v1.0 · Pedidos + Repartidores + Clientes + Zonas + Caja + Portal + PWA
 * ============================================================================ */

declare(strict_types=1);

const APP_NAME      = 'TeloTengo';
const APP_VERSION   = '1.0';
const APP_TIMEZONE  = 'America/Caracas';
const SESSION_NAME  = 'telotengo_sid';
const CRON_KEY      = 'tu_clave_secreta';
const DEBUG         = false;

date_default_timezone_set(APP_TIMEZONE);
error_reporting(DEBUG ? E_ALL : E_ALL & ~E_DEPRECATED & ~E_NOTICE);

$enProduccion = (strpos(__DIR__, '/home/') === 0) || (strpos(__DIR__, '/if0_') !== false);

if ($enProduccion) {
    define('DB_HOST', '             ');   // ← CAMBIAR
    define('DB_NAME', '             ');      // ← CAMBIAR
    define('DB_USER', '             ');                // ← CAMBIAR
    define('DB_PASS', '             ');           // ← CAMBIAR
} else {
    define('DB_HOST', 'localhost');
    define('DB_NAME', 'telotengo');
    define('DB_USER', 'root');
    define('DB_PASS', '');
}

$UPLOAD_DIR   = __DIR__ . '/uploads';
$UPLOAD_FOTOS = $UPLOAD_DIR . '/pedidos';
$LOG_DIR      = __DIR__ . '/logs';
foreach ([$UPLOAD_DIR, $UPLOAD_FOTOS, $LOG_DIR] as $d) if (!is_dir($d)) @mkdir($d, 0755, true);

$LOGO_PATH   = __DIR__ . '/assets/logo.png';
$LOGO_BASE64 = file_exists($LOGO_PATH) ? 'data:image/png;base64,' . base64_encode(file_get_contents($LOGO_PATH)) : '';

if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','httponly'=>true,'samesite'=>'Lax','secure'=>false]);
    session_start();
}

/* ═══════════════════════════════════════════════════════════════════════
 *  BASE DE DATOS
 * ═══════════════════════════════════════════════════════════════════════ */
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    try {
        $b = new PDO('mysql:host='.DB_HOST.';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $b->exec("CREATE DATABASE IF NOT EXISTS `".DB_NAME."` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    } catch (PDOException $e) {}
    $pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    migrar($pdo);
    return $pdo;
}

function migrar(PDO $pdo): void {
    $Q = "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $pdo->exec("CREATE TABLE IF NOT EXISTS usuarios (
        id INT AUTO_INCREMENT PRIMARY KEY,
        usuario VARCHAR(50) NOT NULL UNIQUE,
        nombre VARCHAR(100) NOT NULL,
        rol VARCHAR(50) NOT NULL DEFAULT 'Coordinador',
        telefono VARCHAR(30) NULL,
        pass_hash VARCHAR(255) NOT NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        ultimo_acceso DATETIME NULL,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_usuario (usuario)
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS zonas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(100) NOT NULL UNIQUE,
        tarifa_base DECIMAL(10,2) NOT NULL DEFAULT 0,
        descripcion VARCHAR(255) NULL,
        activa TINYINT(1) NOT NULL DEFAULT 1,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS comercios (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(150) NOT NULL,
        categoria VARCHAR(50) NOT NULL DEFAULT 'Mercado',
        direccion VARCHAR(255) NULL,
        telefono VARCHAR(30) NULL,
        horario VARCHAR(100) NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_categoria (categoria)
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS clientes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(120) NOT NULL,
        telefono VARCHAR(30) NULL,
        email VARCHAR(120) NULL,
        direccion VARCHAR(255) NULL,
        zona_id INT NULL,
        notas TEXT NULL,
        password_hash VARCHAR(255) NULL,
        puntos INT NOT NULL DEFAULT 0,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_nombre (nombre), INDEX idx_telefono (telefono)
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS repartidores (
        id INT AUTO_INCREMENT PRIMARY KEY,
        usuario VARCHAR(50) NULL UNIQUE,
        nombre VARCHAR(120) NOT NULL,
        cedula VARCHAR(30) NULL,
        telefono VARCHAR(30) NOT NULL,
        vehiculo VARCHAR(40) NOT NULL DEFAULT 'MOTO',
        placa VARCHAR(20) NULL,
        zona_id INT NULL,
        comision_pct DECIMAL(5,2) NOT NULL DEFAULT 15.00,
        password_hash VARCHAR(255) NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        en_servicio TINYINT(1) NOT NULL DEFAULT 1,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_usuario (usuario), INDEX idx_activo (activo)
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS pedidos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        codigo VARCHAR(30) NOT NULL UNIQUE,
        cliente_id INT NULL,
        cliente_nombre VARCHAR(120) NOT NULL,
        cliente_telefono VARCHAR(30) NULL,
        cliente_direccion VARCHAR(255) NULL,
        zona_id INT NULL,
        zona_nombre VARCHAR(100) NULL,
        comercio_id INT NULL,
        comercio_nombre VARCHAR(150) NULL,
        comercio_direccion VARCHAR(255) NULL,
        repartidor_id INT NULL,
        repartidor_nombre VARCHAR(120) NULL,
        estado VARCHAR(20) NOT NULL DEFAULT 'PENDIENTE',
        prioridad VARCHAR(15) NOT NULL DEFAULT 'NORMAL',
        fecha_solicitud DATETIME DEFAULT CURRENT_TIMESTAMP,
        fecha_asignacion DATETIME NULL,
        fecha_entrega DATETIME NULL,
        descripcion TEXT NULL,
        notas TEXT NULL,
        subtotal_productos DECIMAL(12,2) NOT NULL DEFAULT 0,
        costo_servicio  DECIMAL(12,2) NOT NULL DEFAULT 0,
        costo_extra     DECIMAL(12,2) NOT NULL DEFAULT 0,
        comision_repartidor DECIMAL(12,2) NOT NULL DEFAULT 0,
        total_cliente   DECIMAL(12,2) NOT NULL DEFAULT 0,
        metodo_pago VARCHAR(30) NULL,
        estado_pago VARCHAR(20) NOT NULL DEFAULT 'PENDIENTE',
        pago_referencia VARCHAR(80) NULL,
        pago_banco VARCHAR(60) NULL,
        pago_monto DECIMAL(12,2) DEFAULT 0,
        cambio DECIMAL(12,2) DEFAULT 0,
        usuario_creador_id INT NULL,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP,
        actualizado DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_estado (estado), INDEX idx_cliente (cliente_id),
        INDEX idx_repartidor (repartidor_id), INDEX idx_fecha (fecha_solicitud)
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS pedido_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        pedido_id INT NOT NULL,
        descripcion VARCHAR(255) NOT NULL,
        cantidad DECIMAL(10,2) NOT NULL DEFAULT 1,
        precio_unitario DECIMAL(10,2) NOT NULL DEFAULT 0,
        subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
        INDEX idx_pedido (pedido_id)
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS pagos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        pedido_id INT NOT NULL,
        metodo VARCHAR(30) NOT NULL,
        monto DECIMAL(12,2) NOT NULL,
        referencia VARCHAR(80) NULL,
        banco VARCHAR(60) NULL,
        nota VARCHAR(255) NULL,
        usuario_id INT NULL,
        fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_pedido (pedido_id), INDEX idx_fecha (fecha)
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS cierres_caja (
        id INT AUTO_INCREMENT PRIMARY KEY,
        fecha DATE NOT NULL UNIQUE,
        total_efectivo DECIMAL(12,2) DEFAULT 0,
        total_pago_movil DECIMAL(12,2) DEFAULT 0,
        total_transferencia DECIMAL(12,2) DEFAULT 0,
        total_punto DECIMAL(12,2) DEFAULT 0,
        total_zelle DECIMAL(12,2) DEFAULT 0,
        total_binance DECIMAL(12,2) DEFAULT 0,
        total_otro DECIMAL(12,2) DEFAULT 0,
        total_general DECIMAL(12,2) DEFAULT 0,
        total_comisiones DECIMAL(12,2) DEFAULT 0,
        num_pedidos INT DEFAULT 0,
        num_entregados INT DEFAULT 0,
        nota TEXT NULL,
        cerrado_por INT NULL,
        cerrado DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS auditoria (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
        usuario_id INT NULL, usuario VARCHAR(100) NULL,
        accion VARCHAR(60) NOT NULL,
        entidad VARCHAR(40) NULL, entidad_id VARCHAR(40) NULL,
        detalle TEXT NULL, ip VARCHAR(45) NULL,
        INDEX idx_fecha (fecha), INDEX idx_accion (accion)
    ) $Q");

    /* ── Seeds ── */
    $n = (int)$pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn();
    if ($n === 0) {
        $st = $pdo->prepare("INSERT INTO usuarios (usuario,nombre,rol,pass_hash,activo) VALUES (?,?,?,?,1)");
        $st->execute(['admin','Administrador','Administrador', password_hash('admin2026', PASSWORD_DEFAULT)]);
        $st->execute(['coordinador','Coordinador','Coordinador', password_hash('coord2026', PASSWORD_DEFAULT)]);
        $st->execute(['repartidor1','Repartidor 1','Repartidor', password_hash('repartidor2026', PASSWORD_DEFAULT)]);
    }

    $n = (int)$pdo->query("SELECT COUNT(*) FROM zonas")->fetchColumn();
    if ($n === 0) {
        $seed = [
            ['Centro', 3.00, 'Zona céntrica'],
            ['Norte', 4.00, 'Zona norte'],
            ['Sur', 4.00, 'Zona sur'],
            ['Este', 5.00, 'Zona este'],
            ['Oeste', 5.00, 'Zona oeste'],
            ['Foránea', 8.00, 'Zonas alejadas'],
        ];
        $st = $pdo->prepare("INSERT INTO zonas (nombre,tarifa_base,descripcion) VALUES (?,?,?)");
        foreach ($seed as $z) $st->execute($z);
    }

    $n = (int)$pdo->query("SELECT COUNT(*) FROM comercios")->fetchColumn();
    if ($n === 0) {
        $seed = [
            ['Mercado Central','Mercado','Calle Principal #12','0412-1112233'],
            ['Ferretería El Tornillo','Ferretería','Av. Industrial','0414-2223344'],
            ['Farmacia La Salud','Farmacia','Calle 5 con Av. 8','0416-3334455'],
            ['Panadería El Trigal','Panadería','Calle 10 #23','0424-4445566'],
            ['Supermercado Ahorro','Supermercado','CC Plaza, PB','0412-5556677'],
            ['Boutique Moda','Ropa','CC Centro, L-12','0414-6667788'],
            ['Zapatería Pies Felices','Calzado','Calle 7 #5','0416-7778899'],
            ['Bodegón Doña Rosa','Bodegón','Calle Sucre #45','0424-8889900'],
        ];
        $st = $pdo->prepare("INSERT INTO comercios (nombre,categoria,direccion,telefono) VALUES (?,?,?,?)");
        foreach ($seed as $c) $st->execute($c);
    }

    $n = (int)$pdo->query("SELECT COUNT(*) FROM repartidores")->fetchColumn();
    if ($n === 0) {
        $pdo->exec("INSERT INTO repartidores (usuario,nombre,telefono,vehiculo,placa,comision_pct,password_hash,activo) VALUES
            ('repartidor1','Carlos Pérez','0412-1001001','MOTO','AB123CD',15.00,'".password_hash('repartidor2026', PASSWORD_DEFAULT)."',1),
            ('repartidor2','Luis Gómez','0414-2002002','MOTO','EF456GH',15.00,'".password_hash('repartidor2026', PASSWORD_DEFAULT)."',1)");
    }
}

/* ═══════════════════════════════════════════════════════════════════════
 *  HELPERS
 * ═══════════════════════════════════════════════════════════════════════ */
function csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_check(?string $t): void { if (!$t || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) json_error('CSRF inválido', 419); }
function json_out($d, int $c = 200): void { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
function json_error(string $m, int $c = 400): void { json_out(['error'=>$m], $c); }
function body_json(): array { $r = file_get_contents('php://input'); if (!$r) return []; $j = json_decode($r, true); return is_array($j) ? $j : []; }
function current_user(): ?array { return $_SESSION['usuario'] ?? null; }
function current_repartidor(): ?array { return $_SESSION['repartidor'] ?? null; }
function current_cliente(): ?array { return $_SESSION['cliente'] ?? null; }
function require_user(): array { $u = current_user(); if (!$u) json_error('No autenticado', 401); return $u; }

function auditar(string $accion, ?string $ent = null, $entId = null, $detalle = null): void {
    try {
        $u = $_SESSION['usuario'] ?? null;
        $r = $_SESSION['repartidor'] ?? null;
        $c = $_SESSION['cliente'] ?? null;
        $nombre = $u['nombre'] ?? ($r['nombre'] ?? ($c ? 'PORTAL:'.$c['nombre'] : null));
        $uid = $u['id'] ?? ($r['id'] ?? null);
        $st = db()->prepare("INSERT INTO auditoria (usuario_id,usuario,accion,entidad,entidad_id,detalle,ip) VALUES (?,?,?,?,?,?,?)");
        $st->execute([$uid,$nombre,$accion,$ent,$entId!==null?(string)$entId:null,
            $detalle!==null?(is_array($detalle)?json_encode($detalle,JSON_UNESCAPED_UNICODE):(string)$detalle):null,
            $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Throwable $e) {}
}

/* ═══════════════════════════════════════════════════════════════════════
 *  PERMISOS
 * ═══════════════════════════════════════════════════════════════════════ */
function rol_actual(): string { $u = current_user(); if ($u) return $u['rol'] ?? ''; if (current_repartidor()) return 'Repartidor'; return ''; }
function puede_crear(): bool    { return in_array(rol_actual(), ['Administrador','Coordinador'], true); }
function puede_editar(): bool   { return in_array(rol_actual(), ['Administrador','Coordinador'], true); }
function puede_admin(): bool    { return rol_actual() === 'Administrador'; }
function es_repartidor(): bool  { return rol_actual() === 'Repartidor'; }

function require_crear(): void   { if (!puede_crear())   json_error('🚫 Sin permiso para crear', 403); }
function require_editor(): void  { if (!puede_editar())  json_error('🚫 Sin permiso para editar', 403); }
function require_admin(): void   { if (!puede_admin())   json_error('🚫 Solo Administrador', 403); }

/* ═══════════════════════════════════════════════════════════════════════
 *  CRUD · PEDIDOS
 * ═══════════════════════════════════════════════════════════════════════ */
const ESTADOS_PEDIDO   = ['PENDIENTE','ASIGNADO','EN_COMPRA','EN_CAMINO','ENTREGADO','CANCELADO'];
const ESTADOS_PAGO     = ['PENDIENTE','PARCIAL','PAGADO','REEMBOLSADO'];
const METODOS_PAGO     = ['EFECTIVO','TRANSFERENCIA','PAGO_MOVIL','PUNTO','ZELLE','BINANCE','OTRO'];
const PRIORIDADES      = ['BAJA','NORMAL','ALTA','URGENTE'];
const VEHICULOS        = ['MOTO','CARRO','BICICLETA','A_PIE'];

function generar_codigo_pedido(): string {
    $prefix = 'TT-' . date('ymd');
    $st = db()->prepare("SELECT COUNT(*) FROM pedidos WHERE codigo LIKE ?");
    $st->execute([$prefix.'%']);
    return $prefix . '-' . str_pad((string)((int)$st->fetchColumn()+1), 4, '0', STR_PAD_LEFT);
}

function listar_pedidos(?string $estado = null, ?int $repartidorId = null, ?string $desde = null, ?string $hasta = null, ?string $q = null): array {
    $sql = "SELECT p.* FROM pedidos p WHERE 1=1";
    $pr = [];
    if ($estado)       { $sql .= " AND p.estado = ?";       $pr[] = $estado; }
    if ($repartidorId) { $sql .= " AND p.repartidor_id = ?"; $pr[] = $repartidorId; }
    if ($desde)        { $sql .= " AND DATE(p.fecha_solicitud) >= ?"; $pr[] = $desde; }
    if ($hasta)        { $sql .= " AND DATE(p.fecha_solicitud) <= ?"; $pr[] = $hasta; }
    if ($q)            { $sql .= " AND (p.codigo LIKE ? OR p.cliente_nombre LIKE ? OR p.cliente_telefono LIKE ?)";
                         $pr[] = "%$q%"; $pr[] = "%$q%"; $pr[] = "%$q%"; }
    $sql .= " ORDER BY p.fecha_solicitud DESC, p.id DESC LIMIT 500";
    $st = db()->prepare($sql); $st->execute($pr);
    $rows = $st->fetchAll();
    foreach ($rows as &$r) {
        foreach (['subtotal_productos','costo_servicio','costo_extra','comision_repartidor','total_cliente','pago_monto','cambio'] as $k) $r[$k] = (float)$r[$k];
        $r['id'] = (int)$r['id'];
    }
    return $rows;
}

function obtener_pedido(int $id): ?array {
    $st = db()->prepare("SELECT * FROM pedidos WHERE id=?");
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) return null;
    foreach (['subtotal_productos','costo_servicio','costo_extra','comision_repartidor','total_cliente','pago_monto','cambio'] as $k) $r[$k] = (float)$r[$k];
    $r['id'] = (int)$r['id'];
    $st = db()->prepare("SELECT * FROM pedido_items WHERE pedido_id=?");
    $st->execute([$id]);
    $r['items'] = $st->fetchAll();
    return $r;
}

function guardar_pedido(array $p, array $usuario): array {
    $id = (int)($p['id'] ?? 0);
    $estado = strtoupper(trim($p['estado'] ?? 'PENDIENTE'));
    if (!in_array($estado, ESTADOS_PEDIDO, true)) $estado = 'PENDIENTE';
    $metodo = strtoupper(trim($p['metodo_pago'] ?? ''));
    if ($metodo && !in_array($metodo, METODOS_PAGO, true)) $metodo = 'OTRO';
    $prioridad = strtoupper(trim($p['prioridad'] ?? 'NORMAL'));
    if (!in_array($prioridad, PRIORIDADES, true)) $prioridad = 'NORMAL';

    if (empty(trim($p['cliente_nombre'] ?? ''))) throw new Exception('Cliente obligatorio');
    if (empty(trim($p['descripcion'] ?? ''))) throw new Exception('Descripción del pedido obligatoria');

    $subtotal = (float)($p['subtotal_productos'] ?? 0);
    $servicio = (float)($p['costo_servicio'] ?? 0);
    $extra    = (float)($p['costo_extra'] ?? 0);
    $comisionPct = (float)($p['comision_pct'] ?? 15);
    $comision = round($servicio * $comisionPct / 100, 2);
    $total = $subtotal + $servicio + $extra;

    $vals = [
        trim($p['cliente_nombre']), trim($p['cliente_telefono'] ?? ''),
        trim($p['cliente_direccion'] ?? ''),
        !empty($p['cliente_id']) ? (int)$p['cliente_id'] : null,
        !empty($p['zona_id']) ? (int)$p['zona_id'] : null,
        trim($p['zona_nombre'] ?? ''),
        !empty($p['comercio_id']) ? (int)$p['comercio_id'] : null,
        trim($p['comercio_nombre'] ?? ''),
        trim($p['comercio_direccion'] ?? ''),
        !empty($p['repartidor_id']) ? (int)$p['repartidor_id'] : null,
        trim($p['repartidor_nombre'] ?? ''),
        $estado, $prioridad,
        trim($p['descripcion']), trim($p['notas'] ?? ''),
        $subtotal, $servicio, $extra, $comision, $total,
        $metodo ?: null, trim($p['estado_pago'] ?? 'PENDIENTE'),
        trim($p['pago_referencia'] ?? ''), trim($p['pago_banco'] ?? ''),
        (float)($p['pago_monto'] ?? 0), (float)($p['cambio'] ?? 0),
    ];

    if ($id > 0) {
        $vals[] = $id;
        db()->prepare("UPDATE pedidos SET
            cliente_nombre=?,cliente_telefono=?,cliente_direccion=?,cliente_id=?,
            zona_id=?,zona_nombre=?,comercio_id=?,comercio_nombre=?,comercio_direccion=?,
            repartidor_id=?,repartidor_nombre=?,estado=?,prioridad=?,
            descripcion=?,notas=?,subtotal_productos=?,costo_servicio=?,costo_extra=?,
            comision_repartidor=?,total_cliente=?,metodo_pago=?,estado_pago=?,
            pago_referencia=?,pago_banco=?,pago_monto=?,cambio=?
            WHERE id=?")->execute($vals);
        auditar('editar_pedido','pedido',$id);
    } else {
        $codigo = $p['codigo'] ?? generar_codigo_pedido();
        $vals[] = $codigo;
        $vals[] = $usuario['id'] ?? null;
        db()->prepare("INSERT INTO pedidos
            (cliente_nombre,cliente_telefono,cliente_direccion,cliente_id,
             zona_id,zona_nombre,comercio_id,comercio_nombre,comercio_direccion,
             repartidor_id,repartidor_nombre,estado,prioridad,
             descripcion,notas,subtotal_productos,costo_servicio,costo_extra,
             comision_repartidor,total_cliente,metodo_pago,estado_pago,
             pago_referencia,pago_banco,pago_monto,cambio,codigo,usuario_creador_id)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute($vals);
        $id = (int)db()->lastInsertId();
        auditar('crear_pedido','pedido',$id);
    }

    if (isset($p['items']) && is_array($p['items'])) {
        db()->prepare("DELETE FROM pedido_items WHERE pedido_id=?")->execute([$id]);
        $sti = db()->prepare("INSERT INTO pedido_items (pedido_id,descripcion,cantidad,precio_unitario,subtotal) VALUES (?,?,?,?,?)");
        foreach ($p['items'] as $it) {
            $desc = trim($it['descripcion'] ?? ''); if (!$desc) continue;
            $cant = (float)($it['cantidad'] ?? 1);
            $precio = (float)($it['precio_unitario'] ?? 0);
            $sti->execute([$id,$desc,$cant,$precio,$cant*$precio]);
        }
    }

    if (!empty($p['asignar_repartidor']) && $estado === 'ASIGNADO') {
        db()->prepare("UPDATE pedidos SET fecha_asignacion=NOW() WHERE id=? AND fecha_asignacion IS NULL")->execute([$id]);
    }
    if ($estado === 'ENTREGADO') {
        db()->prepare("UPDATE pedidos SET fecha_entrega=NOW() WHERE id=? AND fecha_entrega IS NULL")->execute([$id]);
    }
     // Auto-crear cliente si no existe
    if (empty($p['cliente_id']) && !empty($p['cliente_telefono'])) {
        // Normalizar el teléfono del pedido (quitar guiones, espacios, etc.)
        $telLimpio = preg_replace('/[^0-9]/', '', $p['cliente_telefono']);
        
        // Buscar si ya existe un cliente con ese teléfono (comparación flexible)
        $stChk = db()->prepare("SELECT id FROM clientes 
            WHERE REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(telefono,'-',''),' ',''),'(',''),')',''),'+','') = ? 
            LIMIT 1");
        $stChk->execute([$telLimpio]);
        $cliExistente = $stChk->fetch();
        
        if (!$cliExistente) {
            // Crear nuevo cliente
            db()->prepare("INSERT INTO clientes (nombre, telefono, direccion, zona_id, activo) VALUES (?,?,?,?,1)")
                ->execute([
                    trim($p['cliente_nombre']),
                    trim($p['cliente_telefono']),
                    trim($p['cliente_direccion'] ?? ''),
                    !empty($p['zona_id']) ? (int)$p['zona_id'] : null,
                ]);
            $nuevoClienteId = (int)db()->lastInsertId();
            db()->prepare("UPDATE pedidos SET cliente_id=? WHERE id=?")->execute([$nuevoClienteId, $id]);
            auditar('crear_cliente_auto','cliente',$nuevoClienteId,['desde_pedido'=>$id]);
        } else {
            // Vincular el pedido al cliente ya existente
            db()->prepare("UPDATE pedidos SET cliente_id=? WHERE id=?")->execute([(int)$cliExistente['id'], $id]);
        }
    }

    return obtener_pedido($id);
}  
   
function eliminar_pedido(int $id): void {
    db()->prepare("DELETE FROM pedido_items WHERE pedido_id=?")->execute([$id]);
    db()->prepare("DELETE FROM pagos WHERE pedido_id=?")->execute([$id]);
    db()->prepare("DELETE FROM pedidos WHERE id=?")->execute([$id]);
    auditar('eliminar_pedido','pedido',$id);
}

function cambiar_estado_pedido(int $id, string $estado): array {
    $estado = strtoupper(trim($estado));
    if (!in_array($estado, ESTADOS_PEDIDO, true)) throw new Exception('Estado inválido');
    db()->prepare("UPDATE pedidos SET estado=? WHERE id=?")->execute([$estado,$id]);
    if ($estado === 'ENTREGADO') db()->prepare("UPDATE pedidos SET fecha_entrega=NOW() WHERE id=? AND fecha_entrega IS NULL")->execute([$id]);
    if ($estado === 'ASIGNADO')  db()->prepare("UPDATE pedidos SET fecha_asignacion=NOW() WHERE id=? AND fecha_asignacion IS NULL")->execute([$id]);
    auditar('estado_pedido','pedido',$id,['nuevo'=>$estado]);
    return obtener_pedido($id) ?? [];
}

/* ═══════════════════════════════════════════════════════════════════════
 *  CRUD · REPARTIDORES / CLIENTES / COMERCIOS / ZONAS / PAGOS
 * ═══════════════════════════════════════════════════════════════════════ */
function listar_repartidores(bool $soloActivos = false): array {
    $w = $soloActivos ? " WHERE activo=1 AND en_servicio=1" : "";
    $rows = db()->query("SELECT id,usuario,nombre,cedula,telefono,vehiculo,placa,zona_id,comision_pct,activo,en_servicio,creado FROM repartidores $w ORDER BY nombre")->fetchAll();
    foreach ($rows as &$r) { $r['id']=(int)$r['id']; $r['comision_pct']=(float)$r['comision_pct']; $r['activo']=(int)$r['activo']; $r['en_servicio']=(int)$r['en_servicio']; }
    return $rows;
}
function guardar_repartidor(array $r): int {
    $id = (int)($r['id'] ?? 0);
    $nombre = trim($r['nombre'] ?? ''); if (!$nombre) throw new Exception('Nombre obligatorio');
    $telefono = trim($r['telefono'] ?? ''); if (!$telefono) throw new Exception('Teléfono obligatorio');
    $usuario = strtolower(trim($r['usuario'] ?? ''));
    $vehiculo = strtoupper(trim($r['vehiculo'] ?? 'MOTO'));
    if (!in_array($vehiculo, VEHICULOS, true)) $vehiculo = 'MOTO';
    $vals = [$usuario ?: null,$nombre,trim($r['cedula'] ?? ''),$telefono,$vehiculo,
             trim($r['placa'] ?? ''),!empty($r['zona_id'])?(int)$r['zona_id']:null,
             (float)($r['comision_pct'] ?? 15), !empty($r['activo'])?1:0, !empty($r['en_servicio'])?1:0];
    if ($id > 0) {
        $vals[] = $id;
        db()->prepare("UPDATE repartidores SET usuario=?,nombre=?,cedula=?,telefono=?,vehiculo=?,placa=?,zona_id=?,comision_pct=?,activo=?,en_servicio=? WHERE id=?")->execute($vals);
    } else {
        $pass = trim($r['password'] ?? 'repartidor2026');
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $vals[] = $hash;
        db()->prepare("INSERT INTO repartidores (usuario,nombre,cedula,telefono,vehiculo,placa,zona_id,comision_pct,activo,en_servicio,password_hash) VALUES (?,?,?,?,?,?,?,?,?,?,?)")->execute($vals);
        $id = (int)db()->lastInsertId();
    }
    auditar('guardar_repartidor','repartidor',$id);
    return $id;
}
function eliminar_repartidor(int $id): void { db()->prepare("DELETE FROM repartidores WHERE id=?")->execute([$id]); auditar('eliminar_repartidor','repartidor',$id); }
function set_password_repartidor(int $id, string $pass): void {
    if (strlen($pass) < 6) throw new Exception('Contraseña muy corta');
    db()->prepare("UPDATE repartidores SET password_hash=? WHERE id=?")->execute([password_hash($pass, PASSWORD_DEFAULT),$id]);
    auditar('set_password_repartidor','repartidor',$id);
}

function listar_clientes(): array {
    return db()->query("SELECT id,nombre,telefono,email,direccion,zona_id,notas,activo,puntos, UNIX_TIMESTAMP(creado)*1000 AS timestamp FROM clientes ORDER BY nombre")->fetchAll();
}
function guardar_cliente(array $c): int {
    $id = (int)($c['id'] ?? 0);
    $nombre = trim($c['nombre'] ?? ''); if (!$nombre) throw new Exception('Nombre obligatorio');
    $vals = [$nombre,trim($c['telefono'] ?? ''),trim($c['email'] ?? ''),trim($c['direccion'] ?? ''),
             !empty($c['zona_id'])?(int)$c['zona_id']:null,trim($c['notas'] ?? ''),!empty($c['activo'])?1:0];
    if ($id > 0) { $vals[] = $id; db()->prepare("UPDATE clientes SET nombre=?,telefono=?,email=?,direccion=?,zona_id=?,notas=?,activo=? WHERE id=?")->execute($vals); }
    else { db()->prepare("INSERT INTO clientes (nombre,telefono,email,direccion,zona_id,notas,activo) VALUES (?,?,?,?,?,?,?)")->execute($vals); $id = (int)db()->lastInsertId(); }
    auditar('guardar_cliente','cliente',$id);
    return $id;
}
function eliminar_cliente(int $id): void { db()->prepare("DELETE FROM clientes WHERE id=?")->execute([$id]); auditar('eliminar_cliente','cliente',$id); }
function set_password_cliente(int $id, string $pass): void {
    if (strlen($pass) < 4) throw new Exception('Contraseña muy corta');
    db()->prepare("UPDATE clientes SET password_hash=?, activo=1 WHERE id=?")->execute([password_hash($pass, PASSWORD_DEFAULT),$id]);
    auditar('set_password_cliente','cliente',$id);
}

function listar_comercios(bool $soloActivos = false): array {
    $w = $soloActivos ? " WHERE activo=1" : "";
    return db()->query("SELECT id,nombre,categoria,direccion,telefono,horario,activo FROM comercios $w ORDER BY categoria, nombre")->fetchAll();
}
function guardar_comercio(array $c): int {
    $id = (int)($c['id'] ?? 0);
    $n = trim($c['nombre'] ?? ''); if (!$n) throw new Exception('Nombre obligatorio');
    $vals = [$n,trim($c['categoria'] ?? 'Mercado'),trim($c['direccion'] ?? ''),trim($c['telefono'] ?? ''),trim($c['horario'] ?? ''),!empty($c['activo'])?1:0];
    if ($id > 0) { $vals[] = $id; db()->prepare("UPDATE comercios SET nombre=?,categoria=?,direccion=?,telefono=?,horario=?,activo=? WHERE id=?")->execute($vals); }
    else { db()->prepare("INSERT INTO comercios (nombre,categoria,direccion,telefono,horario,activo) VALUES (?,?,?,?,?,?)")->execute($vals); $id = (int)db()->lastInsertId(); }
    auditar('guardar_comercio','comercio',$id);
    return $id;
}
function eliminar_comercio(int $id): void { db()->prepare("DELETE FROM comercios WHERE id=?")->execute([$id]); auditar('eliminar_comercio','comercio',$id); }

function listar_zonas(bool $soloActivas = false): array {
    $w = $soloActivas ? " WHERE activa=1" : "";
    return db()->query("SELECT id,nombre,tarifa_base AS tarifaBase,descripcion,activa FROM zonas $w ORDER BY nombre")->fetchAll();
}
function guardar_zona(array $z): int {
    $id = (int)($z['id'] ?? 0);
    $n = trim($z['nombre'] ?? ''); if (!$n) throw new Exception('Nombre obligatorio');
    $vals = [$n,(float)($z['tarifaBase'] ?? 0),trim($z['descripcion'] ?? ''),!empty($z['activa'])?1:0];
    if ($id > 0) { $vals[] = $id; db()->prepare("UPDATE zonas SET nombre=?,tarifa_base=?,descripcion=?,activa=? WHERE id=?")->execute($vals); }
    else { db()->prepare("INSERT INTO zonas (nombre,tarifa_base,descripcion,activa) VALUES (?,?,?,?)")->execute($vals); $id = (int)db()->lastInsertId(); }
    auditar('guardar_zona','zona',$id);
    return $id;
}
function eliminar_zona(int $id): void { db()->prepare("DELETE FROM zonas WHERE id=?")->execute([$id]); auditar('eliminar_zona','zona',$id); }

function registrar_pago(int $pedidoId, string $metodo, float $monto, string $referencia = '', string $banco = '', string $nota = ''): array {
    $metodo = strtoupper(trim($metodo));
    if (!in_array($metodo, METODOS_PAGO, true)) throw new Exception('Método de pago inválido');
    if ($monto <= 0) throw new Exception('Monto debe ser mayor a 0');
    $pdo = db(); $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT total_cliente, pago_monto FROM pedidos WHERE id=? FOR UPDATE");
        $st->execute([$pedidoId]); $p = $st->fetch();
        if (!$p) throw new Exception('Pedido no encontrado');
        $nuevoPagado = (float)$p['pago_monto'] + $monto;
        $total = (float)$p['total_cliente'];
        $estado = $nuevoPagado >= $total ? 'PAGADO' : ($nuevoPagado > 0 ? 'PARCIAL' : 'PENDIENTE');
        $u = current_user();
        $pdo->prepare("INSERT INTO pagos (pedido_id,metodo,monto,referencia,banco,nota,usuario_id) VALUES (?,?,?,?,?,?,?)")
            ->execute([$pedidoId,$metodo,$monto,$referencia,$banco,$nota,$u['id'] ?? null]);
        $pdo->prepare("UPDATE pedidos SET pago_monto=?, estado_pago=?, metodo_pago=?, pago_referencia=?, pago_banco=? WHERE id=?")
            ->execute([$nuevoPagado,$estado,$metodo,$referencia,$banco,$pedidoId]);
        $pdo->commit();
        auditar('registrar_pago','pedido',$pedidoId,['metodo'=>$metodo,'monto'=>$monto]);
        return ['estado_pago'=>$estado,'total_pagado'=>$nuevoPagado,'pendiente'=>max(0,$total-$nuevoPagado)];
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
}

/* ═══════════════════════════════════════════════════════════════════════
 *  CAJA · DASHBOARD
 * ═══════════════════════════════════════════════════════════════════════ */
function calcular_caja_dia(string $fecha): array {
    $st = db()->prepare("SELECT metodo_pago AS metodo, COUNT(*) AS n, SUM(total_cliente) AS total, SUM(comision_repartidor) AS comision
        FROM pedidos WHERE DATE(fecha_solicitud)=? AND estado='ENTREGADO' AND estado_pago='PAGADO' GROUP BY metodo_pago");
    $st->execute([$fecha]);
    $tot = ['EFECTIVO'=>0,'TRANSFERENCIA'=>0,'PAGO_MOVIL'=>0,'PUNTO'=>0,'ZELLE'=>0,'BINANCE'=>0,'OTRO'=>0,'SIN_ESPECIFICAR'=>0];
    $com = 0; $num = 0;
    foreach ($st->fetchAll() as $r) {
        $k = $r['metodo'] ?: 'SIN_ESPECIFICAR';
        if (!isset($tot[$k])) $k = 'OTRO';
        $tot[$k] += (float)$r['total'];
        $com += (float)$r['comision'];
        $num += (int)$r['n'];
    }
    $st2 = db()->prepare("SELECT COUNT(*) FROM pedidos WHERE DATE(fecha_solicitud)=?");
    $st2->execute([$fecha]); $totalDia = (int)$st2->fetchColumn();
    $st3 = db()->prepare("SELECT COUNT(*) FROM pedidos WHERE DATE(fecha_solicitud)=? AND estado='ENTREGADO'");
    $st3->execute([$fecha]); $entregados = (int)$st3->fetchColumn();
    return ['fecha'=>$fecha,'totales'=>$tot,'totalGeneral'=>array_sum($tot),'totalComisiones'=>$com,
            'numPedidos'=>$totalDia,'numEntregados'=>$entregados,'yaCerrado'=>obtener_cierre($fecha)];
}
function obtener_cierre(string $fecha): ?array {
    $st = db()->prepare("SELECT * FROM cierres_caja WHERE fecha=? LIMIT 1"); $st->execute([$fecha]); return $st->fetch() ?: null;
}
function cerrar_caja(string $fecha, string $nota = ''): array {
    if (obtener_cierre($fecha)) throw new Exception('La caja ya fue cerrada');
    $c = calcular_caja_dia($fecha); $t = $c['totales'];
    db()->prepare("INSERT INTO cierres_caja
        (fecha,total_efectivo,total_pago_movil,total_transferencia,total_punto,
         total_zelle,total_binance,total_otro,total_general,total_comisiones,
         num_pedidos,num_entregados,nota,cerrado_por)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$fecha,$t['EFECTIVO'],$t['PAGO_MOVIL'],$t['TRANSFERENCIA'],$t['PUNTO'],
                   $t['ZELLE'],$t['BINANCE'],$t['OTRO']+$t['SIN_ESPECIFICAR'],
                   $c['totalGeneral'],$c['totalComisiones'],$c['numPedidos'],$c['numEntregados'],
                   $nota, current_user()['id'] ?? null]);
    return obtener_cierre($fecha) ?? [];
}
function listar_cierres(int $lim = 60): array {
    $lim = max(1,min(365,$lim));
    return db()->query("SELECT cc.*, u.nombre AS cerradoPorNombre FROM cierres_caja cc
        LEFT JOIN usuarios u ON u.id = cc.cerrado_por ORDER BY cc.fecha DESC LIMIT $lim")->fetchAll();
}

function dashboard_stats(): array {
    $pdo = db(); $hoy = date('Y-m-d');
    return [
        'pedidos_hoy'       => (int)$pdo->query("SELECT COUNT(*) FROM pedidos WHERE DATE(fecha_solicitud)='$hoy'")->fetchColumn(),
        'pendientes'        => (int)$pdo->query("SELECT COUNT(*) FROM pedidos WHERE estado='PENDIENTE'")->fetchColumn(),
        'en_curso'          => (int)$pdo->query("SELECT COUNT(*) FROM pedidos WHERE estado IN ('ASIGNADO','EN_COMPRA','EN_CAMINO')")->fetchColumn(),
        'entregados_hoy'    => (int)$pdo->query("SELECT COUNT(*) FROM pedidos WHERE DATE(fecha_entrega)='$hoy'")->fetchColumn(),
        'repartidores_on'   => (int)$pdo->query("SELECT COUNT(*) FROM repartidores WHERE activo=1 AND en_servicio=1")->fetchColumn(),
        'clientes_total'    => (int)$pdo->query("SELECT COUNT(*) FROM clientes WHERE activo=1")->fetchColumn(),
        'ingresos_hoy'      => (float)($pdo->query("SELECT COALESCE(SUM(total_cliente),0) FROM pedidos WHERE DATE(fecha_entrega)='$hoy' AND estado='ENTREGADO'")->fetchColumn() ?: 0),
        'comisiones_hoy'    => (float)($pdo->query("SELECT COALESCE(SUM(comision_repartidor),0) FROM pedidos WHERE DATE(fecha_entrega)='$hoy' AND estado='ENTREGADO'")->fetchColumn() ?: 0),
        'pendiente_pago'    => (float)($pdo->query("SELECT COALESCE(SUM(total_cliente - pago_monto),0) FROM pedidos WHERE estado='ENTREGADO' AND estado_pago<>'PAGADO'")->fetchColumn() ?: 0),
    ];
}

/* ═══════════════════════════════════════════════════════════════════════
 *  USUARIOS STAFF
 * ═══════════════════════════════════════════════════════════════════════ */
function listar_usuarios(): array {
    $rows = db()->query("SELECT id,usuario,nombre,rol,telefono,activo,creado FROM usuarios ORDER BY usuario")->fetchAll();
    foreach ($rows as &$r) $r['activo'] = (int)$r['activo'];
    return $rows;
}
function crear_usuario(string $u, string $n, string $r, string $p, string $tel = ''): array {
    $u = strtolower(trim($u));
    if (!preg_match('/^[a-z0-9_.-]+$/', $u)) throw new Exception('Usuario inválido');
    if (strlen($p) < 6) throw new Exception('Contraseña muy corta');
    $st = db()->prepare("SELECT id FROM usuarios WHERE usuario=?"); $st->execute([$u]);
    if ($st->fetch()) throw new Exception('Usuario ya existe');
    db()->prepare("INSERT INTO usuarios (usuario,nombre,rol,telefono,pass_hash,activo) VALUES (?,?,?,?,?,1)")
        ->execute([$u,$n,$r,$tel,password_hash($p, PASSWORD_DEFAULT)]);
    return ['id'=>(int)db()->lastInsertId(),'usuario'=>$u,'nombre'=>$n,'rol'=>$r,'activo'=>1];
}
function cambiar_password(int $id, string $p): void {
    if (strlen($p) < 6) throw new Exception('Contraseña muy corta');
    db()->prepare("UPDATE usuarios SET pass_hash=? WHERE id=?")->execute([password_hash($p, PASSWORD_DEFAULT),$id]);
}
function toggle_usuario(int $id): int {
    $st = db()->prepare("SELECT usuario,activo FROM usuarios WHERE id=?"); $st->execute([$id]); $u = $st->fetch();
    if (!$u) throw new Exception('Usuario no encontrado');
    if ($u['usuario'] === 'admin') throw new Exception('No se puede desactivar admin');
    $n = $u['activo'] ? 0 : 1;
    db()->prepare("UPDATE usuarios SET activo=? WHERE id=?")->execute([$n,$id]);
    return $n;
}
function borrar_usuario(int $id): void {
    $st = db()->prepare("SELECT usuario FROM usuarios WHERE id=?"); $st->execute([$id]); $u = $st->fetch();
    if (!$u || $u['usuario'] === 'admin') throw new Exception('No permitido');
    db()->prepare("DELETE FROM usuarios WHERE id=?")->execute([$id]);
}
function listar_auditoria(int $lim = 300): array {
    $lim = max(1,min(2000,$lim));
    return db()->query("SELECT id,fecha,usuario,accion,entidad,entidad_id,detalle,ip FROM auditoria ORDER BY id DESC LIMIT $lim")->fetchAll();
}

/* ═══════════════════════════════════════════════════════════════════════
 *  LOGIN / LOGOUT
 * ═══════════════════════════════════════════════════════════════════════ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['__action'] ?? '') === 'login_staff') {
    csrf_check($_POST['csrf'] ?? null);
    $user = strtolower(trim($_POST['usuario'] ?? ''));
    $pass = $_POST['password'] ?? '';
    $err = '';
    if (!$user || !$pass) $err = '⚠ Complete todos los campos';
    else {
        $st = db()->prepare("SELECT * FROM usuarios WHERE usuario=?"); $st->execute([$user]); $u = $st->fetch();
        if (!$u) $err = '❌ Usuario no encontrado';
        elseif (!$u['activo']) $err = '🚫 Usuario desactivado';
        elseif (!password_verify($pass, $u['pass_hash'])) $err = '❌ Contraseña incorrecta';
        else {
            session_regenerate_id(true);
            $_SESSION['usuario'] = ['id'=>(int)$u['id'],'usuario'=>$u['usuario'],'nombre'=>$u['nombre'],'rol'=>$u['rol']];
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            db()->prepare("UPDATE usuarios SET ultimo_acceso=NOW() WHERE id=?")->execute([$u['id']]);
            auditar('login_staff','usuario',$u['id']);
            header('Location: '.$_SERVER['PHP_SELF']); exit;
        }
    }
    if ($err) { $_SESSION['flash_error'] = $err; header('Location: '.$_SERVER['PHP_SELF'].'?login=1'); exit; }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['__action'] ?? '') === 'login_repartidor') {
    csrf_check($_POST['csrf'] ?? null);
    $user = strtolower(trim($_POST['usuario'] ?? ''));
    $pass = $_POST['password'] ?? '';
    $st = db()->prepare("SELECT * FROM repartidores WHERE usuario=? AND activo=1");
    $st->execute([$user]); $r = $st->fetch();
    if ($r && $r['password_hash'] && password_verify($pass, $r['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['repartidor'] = ['id'=>(int)$r['id'],'usuario'=>$r['usuario'],'nombre'=>$r['nombre'],'telefono'=>$r['telefono']];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        auditar('login_repartidor','repartidor',$r['id']);
        header('Location: ?repartidor=1'); exit;
    }
    $_SESSION['flash_error'] = '❌ Credenciales inválidas';
    header('Location: ?repartidor=1'); exit;
}

if (($_GET['action'] ?? '') === 'logout') {
    auditar('logout','usuario', current_user()['id'] ?? (current_repartidor()['id'] ?? null));
    $_SESSION = []; session_destroy();
    header('Location: '.$_SERVER['PHP_SELF']); exit;
}

/* ═══════════════════════════════════════════════════════════════════════
 *  API JSON
 * ═══════════════════════════════════════════════════════════════════════ */
if (isset($_GET['api'])) {
    require_user();
    $body = body_json();
    $action = $body['action'] ?? '';
    $safe = ['list','whoami','stats','repartidores_list','zonas_list','comercios_list','clientes_list','pedido_get'];
    if (!in_array($action, $safe, true)) csrf_check($body['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null));
    try {
        switch ($action) {
            case 'whoami': json_out(['usuario'=>current_user(),'csrf'=>csrf_token()]);
            case 'stats':  json_out(dashboard_stats());
            case 'list':
                json_out(['pedidos'=>listar_pedidos(
                    $body['estado'] ?? null,
                    isset($body['repartidor_id']) ? (int)$body['repartidor_id'] : null,
                    $body['desde'] ?? null,
                    $body['hasta'] ?? null,
                    $body['q'] ?? null
                )]);
            case 'pedido_get': json_out(['pedido'=>obtener_pedido((int)($body['id'] ?? 0))]);
            case 'pedido_save': {
                if ((int)($body['pedido']['id'] ?? 0) > 0) require_editor(); else require_crear();
                json_out(['pedido'=>guardar_pedido($body['pedido'] ?? [], current_user())]);
            }
            case 'pedido_estado': require_editor(); json_out(['pedido'=>cambiar_estado_pedido((int)$body['id'], $body['estado'] ?? '')]);
            case 'pedido_delete': require_editor(); eliminar_pedido((int)($body['id'] ?? 0)); json_out(['ok'=>true]);
            case 'pago_registrar': require_editor();
                json_out(registrar_pago((int)$body['pedido_id'], $body['metodo'] ?? '', (float)$body['monto'],
                    $body['referencia'] ?? '', $body['banco'] ?? '', $body['nota'] ?? ''));

            case 'repartidores_list': json_out(['repartidores'=>listar_repartidores(!empty($body['soloActivos']))]);
            case 'repartidor_save':   require_editor(); json_out(['id'=>guardar_repartidor($body['repartidor'] ?? [])]);
            case 'repartidor_delete': require_editor(); eliminar_repartidor((int)$body['id']); json_out(['ok'=>true]);
            case 'repartidor_password': require_editor(); set_password_repartidor((int)$body['id'], $body['password'] ?? ''); json_out(['ok'=>true]);

            case 'clientes_list': json_out(['clientes'=>listar_clientes()]);
            case 'cliente_save':  require_crear(); json_out(['id'=>guardar_cliente($body['cliente'] ?? [])]);
            case 'cliente_delete': require_editor(); eliminar_cliente((int)$body['id']); json_out(['ok'=>true]);
            case 'cliente_password': require_editor(); set_password_cliente((int)$body['id'], $body['password'] ?? ''); json_out(['ok'=>true]);

            case 'comercios_list': json_out(['comercios'=>listar_comercios(!empty($body['soloActivos']))]);
            case 'comercio_save':  require_editor(); json_out(['id'=>guardar_comercio($body['comercio'] ?? [])]);
            case 'comercio_delete': require_editor(); eliminar_comercio((int)$body['id']); json_out(['ok'=>true]);

            case 'zonas_list':  json_out(['zonas'=>listar_zonas(!empty($body['soloActivas']))]);
            case 'zona_save':   require_editor(); json_out(['id'=>guardar_zona($body['zona'] ?? [])]);
            case 'zona_delete': require_editor(); eliminar_zona((int)$body['id']); json_out(['ok'=>true]);

            case 'caja_dia':    json_out(calcular_caja_dia($body['fecha'] ?? date('Y-m-d')));
            case 'caja_cerrar': require_editor(); json_out(cerrar_caja($body['fecha'] ?? date('Y-m-d'), $body['nota'] ?? ''));
            case 'caja_list':   json_out(['cierres'=>listar_cierres((int)($body['limit'] ?? 60))]);

            case 'users_list': require_admin(); json_out(['usuarios'=>listar_usuarios()]);
            case 'user_create': require_admin(); json_out(['usuario'=>crear_usuario($body['usuario'] ?? '', $body['nombre'] ?? '', $body['rol'] ?? 'Coordinador', $body['password'] ?? '', $body['telefono'] ?? '')]);
            case 'user_password': require_admin(); cambiar_password((int)$body['id'], $body['password'] ?? ''); json_out(['ok'=>true]);
            case 'user_toggle': require_admin(); json_out(['activo'=>toggle_usuario((int)$body['id'])]);
            case 'user_delete': require_admin(); borrar_usuario((int)$body['id']); json_out(['ok'=>true]);
            case 'audit_list':  require_admin(); json_out(['auditoria'=>listar_auditoria((int)($body['limit'] ?? 300))]);
            case 'user_change_my_password': {
                $me = current_user();
                $st = db()->prepare("SELECT pass_hash FROM usuarios WHERE id=?"); $st->execute([$me['id']]); $u = $st->fetch();
                if (!password_verify($body['actual'] ?? '', $u['pass_hash'])) throw new Exception('Contraseña actual incorrecta');
                cambiar_password($me['id'], $body['nueva'] ?? '');
                json_out(['ok'=>true]);
            }

            default: json_error('Acción desconocida: '.$action, 400);
        }
    } catch (Throwable $e) { json_error($e->getMessage(), 400); }
}

/* ═══════════════════════════════════════════════════════════════════════
 *  PORTAL CLIENTE
 * ═══════════════════════════════════════════════════════════════════════ */
if (($_GET['portal'] ?? '') === '1' && !current_user() && !current_cliente()) {
    $err = ''; $csrf = csrf_token();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['__action'] ?? '') === 'login_cliente') {
        csrf_check($_POST['csrf'] ?? null);
        $tel = trim($_POST['telefono'] ?? '');
        $pass = $_POST['password'] ?? '';
        $telLimpio = preg_replace('/[^0-9]/', '', $tel);
$st = db()->prepare("SELECT * FROM clientes 
    WHERE REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(telefono,'-',''),' ',''),'(',''),')',''),'+','') = ? 
    AND activo=1 LIMIT 1");
$st->execute([$telLimpio]);
$cli = $st->fetch();
        if (!$cli) $err = '❌ Teléfono no registrado';
        elseif (!$cli['password_hash']) $err = '⚠️ Pide al coordinador tu contraseña.';
        elseif (!password_verify($pass, $cli['password_hash'])) $err = '❌ Contraseña incorrecta';
        else {
            session_regenerate_id(true);
            $_SESSION['cliente'] = ['id'=>(int)$cli['id'],'nombre'=>$cli['nombre'],'telefono'=>$cli['telefono']];
            header('Location: ?portal=1'); exit;
        }
    }
    ?><!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <link rel="manifest" href="manifest.json">
    <title>Portal Cliente · TeloTengo</title>
    <style>
    *{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'Segoe UI',sans-serif;background:linear-gradient(135deg,#ff6b35,#f7c59f,#1e293b);min-height:100vh;display:flex;justify-content:center;align-items:center;padding:20px}
    .box{background:#fff;border-radius:20px;padding:40px;width:100%;max-width:420px;box-shadow:0 25px 70px rgba(0,0,0,.3);border-top:6px solid #ff6b35;text-align:center}
    h1{font-size:22px;color:#1e293b;margin-bottom:6px}
    .sub{font-size:13px;color:#64748b;margin-bottom:25px}
    .field{margin-bottom:16px;text-align:left}
    .field label{font-size:11px;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:6px;display:block}
    .field input{width:100%;padding:13px 16px;border:2px solid #fed7aa;border-radius:12px;font-size:15px;background:#fffbeb;font-family:inherit}
    .btn{width:100%;padding:14px;background:linear-gradient(135deg,#ff6b35,#ea580c);color:#fff;border:none;border-radius:12px;font-size:15px;font-weight:700;cursor:pointer;margin-top:8px}
    .err{background:#fee2e2;color:#991b1b;padding:12px;border-radius:10px;font-size:12px;margin-bottom:16px;border-left:4px solid #ef4444;text-align:left}
    .info{margin-top:20px;font-size:12px;color:#94a3b8;padding-top:16px;border-top:1px solid #fed7aa}
    .info a{color:#ff6b35;text-decoration:none;font-weight:700}
    </style></head><body>
    <div class="box">
        <div style="font-size:48px;margin-bottom:12px">🛵</div>
        <h1>TeloTengo</h1>
        <div class="sub">Lo que necesites, lo tenemos</div>
        <?php if($err):?><div class="err"><?=htmlspecialchars($err)?></div><?php endif;?>
        <form method="POST">
            <input type="hidden" name="__action" value="login_cliente">
            <input type="hidden" name="csrf" value="<?=htmlspecialchars($csrf)?>">
            <div class="field"><label>📞 Teléfono</label><input type="text" name="telefono" required autofocus></div>
            <div class="field"><label>🔒 Contraseña</label><input type="password" name="password" required></div>
            <button class="btn" type="submit">Entrar</button>
        </form>
        <div class="info">¿Sin contraseña? Pídesela al coordinador · <a href="?">← Staff</a></div>
    </div></body></html><?php
    exit;
}

if (($_GET['portal_logout'] ?? '') === '1') { unset($_SESSION['cliente']); header('Location: ?portal=1'); exit; }

/* Portal: vista del cliente */
if (current_cliente() && ($_GET['portal'] ?? '') === '1') {
    $cliId = (int)$_SESSION['cliente']['id'];
    $cli = db()->query("SELECT * FROM clientes WHERE id=$cliId")->fetch();
    if (!$cli) { unset($_SESSION['cliente']); header('Location: ?portal=1'); exit; }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'crear_pedido') {
        try {
            $desc = trim($_POST['descripcion'] ?? '');
            if (!$desc) throw new Exception('Describe qué necesitas');
            $zonaId = (int)($_POST['zona_id'] ?? 0) ?: null;
            $zonaNombre = ''; $tarifa = 0;
            if ($zonaId) {
                foreach (listar_zonas(true) as $z) if ($z['id'] == $zonaId) { $zonaNombre = $z['nombre']; $tarifa = (float)$z['tarifaBase']; break; }
            }
            $p = [
                'cliente_id' => $cliId,
                'cliente_nombre' => $cli['nombre'],
                'cliente_telefono' => $cli['telefono'],
                'cliente_direccion' => $cli['direccion'],
                'zona_id' => $zonaId, 'zona_nombre' => $zonaNombre,
                'comercio_id' => (int)($_POST['comercio_id'] ?? 0) ?: null,
                'comercio_nombre' => trim($_POST['comercio_nombre'] ?? ''),
                'descripcion' => $desc,
                'notas' => trim($_POST['notas'] ?? '') . ' [Portal]',
                'estado' => 'PENDIENTE', 'prioridad' => 'NORMAL',
                'costo_servicio' => $tarifa,
                'subtotal_productos' => 0, 'costo_extra' => 0,
                'items' => [],
            ];
            guardar_pedido($p, ['id'=>null]);
            $_SESSION['portal_flash'] = '✅ Pedido enviado. Te contactaremos pronto.';
        } catch (Throwable $e) { $_SESSION['portal_flash'] = '❌ '.$e->getMessage(); }
        header('Location: ?portal=1'); exit;
    }

    $flash = $_SESSION['portal_flash'] ?? ''; unset($_SESSION['portal_flash']);
    $st = db()->prepare("SELECT * FROM pedidos WHERE cliente_id=? ORDER BY fecha_solicitud DESC LIMIT 30");
    $st->execute([$cliId]); $misPedidos = $st->fetchAll();
    $zonasPortal = listar_zonas(true);
    $comerciosPortal = listar_comercios(true);
    $estadosLabel = ['PENDIENTE'=>'⏳ Pendiente','ASIGNADO'=>'🛵 Asignado','EN_COMPRA'=>'🛒 En compra','EN_CAMINO'=>'🚀 En camino','ENTREGADO'=>'✅ Entregado','CANCELADO'=>'❌ Cancelado'];
    ?><!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1"><title>Mis Pedidos · TeloTengo</title>
    <style>
    *{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'Segoe UI',sans-serif;background:#fffbeb;padding:15px;color:#1e293b}
    .wrap{max-width:900px;margin:0 auto}
    header{background:linear-gradient(135deg,#ff6b35,#ea580c);color:#fff;padding:24px;border-radius:16px;margin-bottom:18px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;border-bottom:4px solid #fbbf24}
    header h1{font-size:18px}
    .logout{background:rgba(255,255,255,.2);color:#fff;padding:8px 16px;border-radius:20px;text-decoration:none;font-size:12px;font-weight:700}
    .card{background:#fff;border-radius:14px;padding:20px;margin-bottom:16px;box-shadow:0 2px 10px rgba(255,107,53,.08)}
    .card h2{font-size:15px;color:#1e293b;margin-bottom:14px;padding-bottom:8px;border-bottom:2px solid #fffbeb}
    .pedido{padding:12px 14px;border-left:4px solid #ff6b35;border-radius:10px;background:#fffbeb;margin-bottom:10px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}
    .pedido.ENTREGADO{border-left-color:#10b981}
    .pedido.PENDIENTE{border-left-color:#f59e0b}
    .pedido.EN_CAMINO{border-left-color:#3b82f6}
    .btn{background:linear-gradient(135deg,#ff6b35,#ea580c);color:#fff;border:none;padding:12px 22px;border-radius:12px;font-size:14px;font-weight:700;cursor:pointer;width:100%}
    .field{margin-bottom:12px}
    .field label{font-size:11px;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:5px;display:block}
    .field input,.field select,.field textarea{width:100%;padding:11px 14px;border:2px solid #fed7aa;border-radius:10px;font-size:14px;background:#fffbeb;font-family:inherit}
    .tag{display:inline-block;padding:3px 10px;border-radius:10px;font-size:10px;font-weight:700;text-transform:uppercase}
    .tag.ENTREGADO{background:#d1fae5;color:#065f46}
    .tag.PENDIENTE{background:#fef3c7;color:#92400e}
    .tag.ASIGNADO{background:#dbeafe;color:#1e40af}
    .tag.EN_COMPRA{background:#fef3c7;color:#78350f}
    .tag.EN_CAMINO{background:#dbeafe;color:#1e40af}
    .tag.CANCELADO{background:#fee2e2;color:#991b1b}
    .flash{background:#d1fae5;color:#065f46;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:13px;font-weight:600;border-left:4px solid #10b981}
    </style></head><body><div class="wrap">
    <header>
        <div><h1>🛵 Hola, <?=htmlspecialchars($cli['nombre'])?></h1></div>
        <a class="logout" href="?portal=1&portal_logout=1">Cerrar sesión</a>
    </header>
    <?php if($flash): ?><div class="flash"><?=htmlspecialchars($flash)?></div><?php endif; ?>
    <div class="card">
        <h2>🛒 Pedir un mandado</h2>
        <form method="POST">
            <input type="hidden" name="accion" value="crear_pedido">
            <div class="field"><label>¿Qué necesitas? *</label>
                <textarea name="descripcion" rows="3" placeholder="Ej: 2 kg de harina, 1 cartón de huevos, 1 litro de aceite..." required></textarea>
            </div>
            <div class="field"><label>Zona de entrega</label>
                <select name="zona_id">
                    <option value="">-- Selecciona --</option>
                    <?php foreach($zonasPortal as $z): ?>
                        <option value="<?=$z['id']?>"><?=htmlspecialchars($z['nombre'])?> · $<?=number_format((float)$z['tarifaBase'],2)?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Comercio sugerido (opcional)</label>
                <select name="comercio_id">
                    <option value="">-- Cualquiera --</option>
                    <?php foreach($comerciosPortal as $c): ?>
                        <option value="<?=$c['id']?>"><?=htmlspecialchars($c['nombre'])?> · <?=htmlspecialchars($c['categoria'])?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Notas adicionales</label><input type="text" name="notas" placeholder="Opcional"></div>
            <button class="btn" type="submit">✨ Solicitar mandado</button>
        </form>
    </div>
    <div class="card">
        <h2>📚 Mis pedidos</h2>
        <?php if(empty($misPedidos)): ?>
            <p style="color:#94a3b8;text-align:center;padding:20px">Aún no tienes pedidos 🛵</p>
        <?php else: foreach($misPedidos as $p): ?>
            <div class="pedido <?=htmlspecialchars($p['estado'])?>">
                <div>
                    <h4>#<?=htmlspecialchars($p['codigo'])?></h4>
                    <p style="font-size:12px;color:#64748b"><?=htmlspecialchars(substr($p['descripcion'],0,80))?>...</p>
                    <p style="font-size:11px;color:#94a3b8;margin-top:4px">📅 <?=htmlspecialchars($p['fecha_solicitud'])?></p>
                </div>
                <div style="text-align:right">
                    <span class="tag <?=htmlspecialchars($p['estado'])?>"><?=$estadosLabel[$p['estado']] ?? $p['estado']?></span>
                    <p style="margin-top:6px;font-weight:800;color:#ea580c">$<?=number_format((float)$p['total_cliente'],2)?></p>
                </div>
            </div>
        <?php endforeach; endif; ?>
    </div>
    </div></body></html><?php
    exit;
}

/* ═══════════════════════════════════════════════════════════════════════
 *  PORTAL REPARTIDOR
 * ═══════════════════════════════════════════════════════════════════════ */
if (($_GET['repartidor'] ?? '') === '1' && !current_repartidor()) {
    $err = $_SESSION['flash_error'] ?? ''; unset($_SESSION['flash_error']);
    $csrf = csrf_token();
    ?><!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <link rel="manifest" href="manifest.json"><title>Repartidor · TeloTengo</title>
    <style>
    *{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'Segoe UI',sans-serif;background:linear-gradient(135deg,#1e293b,#334155,#ff6b35);min-height:100vh;display:flex;justify-content:center;align-items:center;padding:20px}
    .box{background:#fff;border-radius:20px;padding:40px;width:100%;max-width:420px;box-shadow:0 25px 70px rgba(0,0,0,.3);border-top:6px solid #ff6b35;text-align:center}
    h1{font-size:22px;color:#1e293b;margin-bottom:6px}
    .sub{font-size:13px;color:#64748b;margin-bottom:25px}
    .field{margin-bottom:16px;text-align:left}
    .field label{font-size:11px;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:6px;display:block}
    .field input{width:100%;padding:13px 16px;border:2px solid #fed7aa;border-radius:12px;font-size:15px;background:#fffbeb;font-family:inherit}
    .btn{width:100%;padding:14px;background:linear-gradient(135deg,#1e293b,#0f172a);color:#fff;border:none;border-radius:12px;font-size:15px;font-weight:700;cursor:pointer;margin-top:8px}
    .err{background:#fee2e2;color:#991b1b;padding:12px;border-radius:10px;font-size:12px;margin-bottom:16px;border-left:4px solid #ef4444;text-align:left}
    .info{margin-top:20px;font-size:12px;color:#94a3b8;padding-top:16px;border-top:1px solid #fed7aa}
    .info a{color:#ff6b35;text-decoration:none;font-weight:700}
    </style></head><body>
    <div class="box">
        <div style="font-size:48px;margin-bottom:12px">🛵</div>
        <h1>Portal Repartidor</h1>
        <div class="sub">TeloTengo · Delivery</div>
        <?php if($err):?><div class="err"><?=htmlspecialchars($err)?></div><?php endif;?>
        <form method="POST">
            <input type="hidden" name="__action" value="login_repartidor">
            <input type="hidden" name="csrf" value="<?=htmlspecialchars($csrf)?>">
            <div class="field"><label>👤 Usuario</label><input type="text" name="usuario" required autofocus></div>
            <div class="field"><label>🔒 Contraseña</label><input type="password" name="password" required></div>
            <button class="btn" type="submit">Entrar</button>
        </form>
        <div class="info"><a href="?">← Staff</a> · <a href="?portal=1">Portal cliente →</a></div>
    </div></body></html><?php
    exit;
}

/* Vista repartidor: ver sus pedidos */
if (current_repartidor() && ($_GET['repartidor'] ?? '') === '1') {
    $rId = (int)$_SESSION['repartidor']['id'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'cambiar_estado') {
        try {
            $pid = (int)($_POST['pedido_id'] ?? 0);
            $estado = $_POST['estado'] ?? '';
            $st = db()->prepare("SELECT repartidor_id FROM pedidos WHERE id=?"); $st->execute([$pid]); $r = $st->fetch();
            if (!$r || (int)$r['repartidor_id'] !== $rId) throw new Exception('No autorizado');
            cambiar_estado_pedido($pid, $estado);
            $_SESSION['rep_flash'] = '✅ Estado actualizado';
        } catch (Throwable $e) { $_SESSION['rep_flash'] = '❌ '.$e->getMessage(); }
        header('Location: ?repartidor=1'); exit;
    }
    $flash = $_SESSION['rep_flash'] ?? ''; unset($_SESSION['rep_flash']);
    $st = db()->prepare("SELECT * FROM pedidos WHERE repartidor_id=? AND estado NOT IN ('ENTREGADO','CANCELADO') ORDER BY fecha_solicitud DESC");
    $st->execute([$rId]); $misPedidos = $st->fetchAll();
    $st = db()->prepare("SELECT COUNT(*) FROM pedidos WHERE repartidor_id=? AND DATE(fecha_entrega)=CURDATE() AND estado='ENTREGADO'");
    $st->execute([$rId]); $entregadosHoy = (int)$st->fetchColumn();
    $estadosLabel = ['PENDIENTE'=>'⏳ Pendiente','ASIGNADO'=>'🛵 Asignado','EN_COMPRA'=>'🛒 En compra','EN_CAMINO'=>'🚀 En camino'];
    ?><!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1"><title>Mis Pedidos · TeloTengo</title>
    <style>
    *{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'Segoe UI',sans-serif;background:#f1f5f9;padding:15px;color:#1e293b}
    .wrap{max-width:800px;margin:0 auto}
    header{background:linear-gradient(135deg,#1e293b,#0f172a);color:#fff;padding:22px;border-radius:16px;margin-bottom:16px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;border-bottom:4px solid #ff6b35}
    header h1{font-size:17px}
    .logout{background:rgba(255,107,53,.2);color:#ff6b35;padding:8px 16px;border-radius:20px;text-decoration:none;font-size:12px;font-weight:700}
    .card{background:#fff;border-radius:14px;padding:20px;margin-bottom:16px;box-shadow:0 2px 10px rgba(0,0,0,.06)}
    .card h2{font-size:15px;color:#1e293b;margin-bottom:14px;padding-bottom:8px;border-bottom:2px solid #f1f5f9}
    .pedido{padding:14px;border-left:4px solid #ff6b35;border-radius:10px;background:#fffbeb;margin-bottom:12px}
    .pedido.ASIGNADO{border-left-color:#3b82f6}
    .pedido.EN_COMPRA{border-left-color:#f59e0b}
    .pedido.EN_CAMINO{border-left-color:#10b981}
    .pedido h4{font-size:15px;color:#1e293b;margin-bottom:6px}
    .pedido p{font-size:13px;color:#475569;line-height:1.5}
    .btn{background:linear-gradient(135deg,#ff6b35,#ea580c);color:#fff;border:none;padding:9px 14px;border-radius:9px;font-size:12px;font-weight:700;cursor:pointer;margin-right:6px;margin-top:8px}
    .btn-sec{background:#e2e8f0;color:#1e293b}
    .flash{background:#d1fae5;color:#065f46;padding:12px;border-radius:10px;margin-bottom:14px;font-size:13px;font-weight:600;border-left:4px solid #10b981}
    .kpi{background:linear-gradient(135deg,#ff6b35,#ea580c);color:#fff;padding:16px;border-radius:12px;text-align:center;margin-bottom:16px}
    .kpi .val{font-size:28px;font-weight:800;display:block}
    .kpi .lbl{font-size:11px;text-transform:uppercase;opacity:.9}
    </style></head><body><div class="wrap">
    <header>
        <div><h1>🛵 Hola, <?=htmlspecialchars($_SESSION['repartidor']['nombre'])?></h1></div>
        <a class="logout" href="?action=logout">Cerrar sesión</a>
    </header>
    <?php if($flash): ?><div class="flash"><?=htmlspecialchars($flash)?></div><?php endif; ?>
    <div class="kpi"><span class="val"><?=$entregadosHoy?></span><span class="lbl">Pedidos entregados hoy</span></div>
    <div class="card">
        <h2>📦 Pedidos asignados</h2>
        <?php if(empty($misPedidos)): ?>
            <p style="color:#94a3b8;text-align:center;padding:20px">Sin pedidos asignados 🛵</p>
        <?php else: foreach($misPedidos as $p): ?>
            <div class="pedido <?=htmlspecialchars($p['estado'])?>">
                <h4>#<?=htmlspecialchars($p['codigo'])?> · <?=$estadosLabel[$p['estado']] ?? $p['estado']?></h4>
                <p><strong>👤 Cliente:</strong> <?=htmlspecialchars($p['cliente_nombre'])?> · <?=htmlspecialchars($p['cliente_telefono'])?></p>
                <p><strong>📍 Dirección:</strong> <?=htmlspecialchars($p['cliente_direccion'] ?: '—')?> (<?=htmlspecialchars($p['zona_nombre'] ?: 'sin zona')?>)</p>
                <p><strong>🛒 Comercio:</strong> <?=htmlspecialchars($p['comercio_nombre'] ?: 'A elegir')?></p>
                <p><strong>📝 Descripción:</strong> <?=htmlspecialchars($p['descripcion'])?></p>
                <p><strong>💰 Total a cobrar:</strong> $<?=number_format((float)$p['total_cliente'],2)?> · <strong>Comisión:</strong> $<?=number_format((float)$p['comision_repartidor'],2)?></p>
                <form method="POST" style="display:inline">
                    <input type="hidden" name="accion" value="cambiar_estado">
                    <input type="hidden" name="pedido_id" value="<?=$p['id']?>">
                    <?php if($p['estado']==='ASIGNADO'): ?>
                        <button class="btn" name="estado" value="EN_COMPRA">🛒 Iniciar compra</button>
                    <?php elseif($p['estado']==='EN_COMPRA'): ?>
                        <button class="btn" name="estado" value="EN_CAMINO">🚀 Salir a entregar</button>
                    <?php elseif($p['estado']==='EN_CAMINO'): ?>
                        <button class="btn" name="estado" value="ENTREGADO">✅ Marcar entregado</button>
                    <?php endif; ?>
                </form>
            </div>
        <?php endforeach; endif; ?>
    </div>
    </div></body></html><?php
    exit;
}

/* ═══════════════════════════════════════════════════════════════════════
 *  RENDER LOGIN STAFF
 * ═══════════════════════════════════════════════════════════════════════ */
$USER = current_user();
if (!$USER) {
    $err = $_SESSION['flash_error'] ?? ''; unset($_SESSION['flash_error']);
    $csrf = csrf_token();
    ?><!DOCTYPE html><html lang="es"><head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <link rel="manifest" href="manifest.json">
    <title>Ingresar · <?=APP_NAME?></title>
    <style>
    *{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'Segoe UI',Tahoma,sans-serif;background:linear-gradient(135deg,#1e293b,#ff6b35,#f7c59f);min-height:100vh;display:flex;justify-content:center;align-items:center;padding:20px}
    .login-box{background:#fff;border-radius:16px;padding:35px 40px;width:100%;max-width:440px;box-shadow:0 25px 70px rgba(0,0,0,.4);border-top:5px solid #ff6b35}
    .login-logo{text-align:center;margin-bottom:22px}
    .login-logo img{width:100px;height:100px;object-fit:contain;margin-bottom:12px}
    .login-logo .icon{width:80px;height:80px;background:rgba(255,107,53,.12);border:2px solid #ff6b35;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:38px;margin-bottom:12px}
    .login-logo .company{font-size:13px;font-weight:800;color:#1e293b;letter-spacing:1.5px;text-transform:uppercase;margin-bottom:4px}
    .login-logo .dept{font-size:10px;color:#ff6b35;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;padding:3px 10px;border:1px solid #ff6b35;border-radius:4px;display:inline-block;margin-bottom:10px}
    .login-logo .title{font-size:15px;color:#1e293b;font-weight:700;margin-top:8px}
    .login-field{margin-bottom:16px}
    .login-field label{display:block;font-size:11px;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:6px}
    .login-field input{width:100%;padding:12px 14px;border:2px solid #fed7aa;border-radius:10px;font-size:14px;background:#fffbeb;font-family:inherit}
    .login-field input:focus{outline:none;border-color:#ff6b35;background:#fff}
    .login-btn{width:100%;padding:13px;background:linear-gradient(135deg,#ff6b35,#ea580c);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:700;cursor:pointer;margin-top:8px}
    .login-error{background:#fee2e2;color:#991b1b;padding:10px 14px;border-radius:8px;font-size:12px;margin-bottom:16px;border-left:4px solid #ef4444}
    .login-footer{text-align:center;margin-top:20px;font-size:11px;color:#94a3b8;padding-top:16px;border-top:1px solid #fed7aa;line-height:1.8}
    .login-footer a{color:#ff6b35;text-decoration:none;font-weight:700}
    </style></head><body>
  <div class="login-box">
   <div class="login-logo">
    <img src="assets/logo.png" alt="TeloTengo" onerror="this.style.display='none';this.nextElementSibling.style.display='inline-flex';">
    <div class="icon" style="display:none;">🛵</div>
    <div class="company">TELOTENGO</div>
    <div class="dept">Delivery de Mandados</div>
    <div class="title">🛵 Lo que necesites, lo tenemos</div>
   </div>
   <?php if ($err): ?><div class="login-error"><?=htmlspecialchars($err)?></div><?php endif; ?>
   <form method="POST" autocomplete="on">
    <input type="hidden" name="__action" value="login_staff">
    <input type="hidden" name="csrf" value="<?=htmlspecialchars($csrf)?>">
    <div class="login-field"><label>👤 Usuario</label><input type="text" name="usuario" required autofocus></div>
    <div class="login-field"><label>🔒 Contraseña</label><input type="password" name="password" required></div>
    <button type="submit" class="login-btn">🔓 Iniciar sesión</button>
   </form>
   <div class="login-footer">
    <a href="?repartidor=1">🛵 Portal Repartidor</a> · <a href="?portal=1">👤 Portal Cliente</a>
   </div>
  </div>
</body></html><?php
    exit;
}

/* ═══════════════════════════════════════════════════════════════════════
 *  DATOS Y VISTA PRINCIPAL
 * ═══════════════════════════════════════════════════════════════════════ */
$pedidosIniciales    = listar_pedidos();
$repartidoresIniciales = listar_repartidores();
$clientesIniciales   = listar_clientes();
$comerciosIniciales  = listar_comercios();
$zonasIniciales      = listar_zonas();
$statsIniciales      = dashboard_stats();
$csrf = csrf_token();
$userSafe = ['id'=>$USER['id'],'usuario'=>$USER['usuario'],'nombre'=>$USER['nombre'],'rol'=>$USER['rol']];
$permisos = ['crear'=>puede_crear(),'editar'=>puede_editar(),'admin'=>puede_admin()];
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="manifest" href="manifest.json">
<title><?=APP_NAME?> · Delivery de Mandados</title>
<meta name="theme-color" content="#ff6b35">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Segoe UI',Tahoma,sans-serif;background:#fffbeb;color:#1e293b;line-height:1.5;padding:15px}
.container{max-width:1700px;margin:0 auto}
header{background:linear-gradient(135deg,#1e293b 0%,#334155 50%,#ff6b35 100%);color:#fff;padding:24px 28px;border-radius:14px;margin-bottom:20px;box-shadow:0 6px 20px rgba(255,107,53,.25);border-bottom:4px solid #fbbf24}
.header-top{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:20px}
.header-brand{display:flex;align-items:center;gap:15px}
.logo-box{width:60px;height:60px;background:rgba(251,191,36,.15);border:2px solid #fbbf24;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:28px;flex-shrink:0;overflow:hidden}
.company-name{display:block;font-size:14px;font-weight:700;color:#fbbf24;letter-spacing:1.5px;text-transform:uppercase;margin-bottom:2px}
.dept-label{display:inline-block;font-size:10px;text-transform:uppercase;letter-spacing:2px;color:#fbbf24;font-weight:700;margin-bottom:4px;padding:2px 8px;border:1px solid #fbbf24;border-radius:4px}
header h1{font-size:20px;font-weight:700}
.header-meta{display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:flex-end}
.meta-tag{background:rgba(255,255,255,.10);border:1px solid rgba(255,255,255,.2);padding:5px 12px;border-radius:20px;font-size:11px;white-space:nowrap}
header .stats{display:flex;flex-wrap:wrap;gap:15px;margin-top:20px;padding-top:15px;border-top:1px solid rgba(255,255,255,.15);font-size:11px;text-transform:uppercase;letter-spacing:1px}
header .stats span{background:rgba(255,255,255,.12);padding:6px 14px;border-radius:20px;font-weight:600}
.user-menu{display:flex;align-items:center;gap:10px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);padding:6px 12px 6px 6px;border-radius:30px;cursor:pointer;position:relative}
.user-avatar{width:30px;height:30px;background:#fbbf24;color:#1e293b;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:13px;text-transform:uppercase}
.user-info-text{display:flex;flex-direction:column;line-height:1.2}
.user-info-text .name{font-size:12px;font-weight:700;color:#fff}
.user-info-text .role{font-size:9px;color:#fbbf24;text-transform:uppercase;font-weight:600}
.user-dropdown{position:absolute;top:calc(100% + 8px);right:0;background:#fff;border-radius:10px;box-shadow:0 10px 30px rgba(0,0,0,.2);min-width:250px;padding:8px;display:none;z-index:500}
.user-dropdown.show{display:block}
.user-dropdown-item{padding:10px 14px;font-size:13px;color:#1e293b;cursor:pointer;border-radius:6px;display:flex;align-items:center;gap:8px}
.user-dropdown-item:hover{background:#fffbeb}
.user-dropdown-item.danger{color:#dc2626}
.user-dropdown-divider{height:1px;background:#fffbeb;margin:6px 4px}
.banner-rol{padding:12px 18px;border-radius:10px;margin-bottom:15px;font-size:13px;font-weight:700}
.banner-rol.admin{background:#fed7aa;border-left:4px solid #ea580c;color:#7c2d12}
.banner-rol.coord{background:#dbeafe;border-left:4px solid #3b82f6;color:#1e40af}
.panel{background:#fff;border-radius:14px;padding:20px 25px;margin-bottom:20px;box-shadow:0 2px 10px rgba(255,107,53,.06)}
.panel h2{font-size:17px;color:#1e293b;margin-bottom:15px;padding-bottom:8px;border-bottom:2px solid #fffbeb;display:flex;align-items:center;gap:8px;justify-content:space-between;flex-wrap:wrap}
.panel h2 .title{display:flex;align-items:center;gap:8px}
.panel h2 .badge-count{background:#fed7aa;color:#7c2d12;padding:2px 10px;border-radius:12px;font-size:11px;font-weight:700}
.panel h2 .header-actions{display:flex;gap:8px;margin-left:auto;flex-wrap:wrap}
.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:15px}
.form-group label{display:block;font-size:11px;font-weight:700;text-transform:uppercase;color:#64748b;margin-bottom:4px;letter-spacing:.5px}
.form-group input,.form-group select,.form-group textarea{width:100%;padding:8px 10px;border:2px solid #fed7aa;border-radius:8px;font-size:13px;background:#fffbeb;transition:border .2s;font-family:inherit}
.form-group input:focus,.form-group select:focus{outline:none;border-color:#ff6b35;background:#fff}
.form-group.full{grid-column:1/-1}
.section-title{grid-column:1/-1;font-size:12px;font-weight:700;text-transform:uppercase;color:#ea580c;letter-spacing:1px;padding:8px 0 4px;border-bottom:1px solid #fffbeb;margin-top:5px}
.form-actions{display:flex;flex-wrap:wrap;gap:10px;padding-top:15px;border-top:1px solid #fffbeb}
.btn{padding:9px 16px;border:none;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;transition:all .2s;display:inline-flex;align-items:center;gap:6px;font-family:inherit}
.btn:hover{transform:translateY(-1px)}
.btn-primary{background:#ff6b35;color:#fff}
.btn-success{background:#10b981;color:#fff}
.btn-warning{background:#f59e0b;color:#fff}
.btn-danger{background:#ef4444;color:#fff}
.btn-outline{background:#fff;color:#ff6b35;border:2px solid #ff6b35}
.btn-pdf{background:#7c2d12;color:#fff}
.btn-sm{padding:5px 10px;font-size:11px}
.btn-icon{padding:5px 8px}
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px}
.kpi{background:linear-gradient(135deg,#ff6b35,#ea580c);color:#fff;padding:16px;border-radius:12px;text-align:center}
.kpi.dark{background:linear-gradient(135deg,#1e293b,#0f172a)}
.kpi.green{background:linear-gradient(135deg,#10b981,#059669)}
.kpi.orange{background:linear-gradient(135deg,#f59e0b,#d97706)}
.kpi.blue{background:linear-gradient(135deg,#3b82f6,#1d4ed8)}
.kpi.teal{background:linear-gradient(135deg,#14b8a6,#0d9488)}
.kpi.red{background:linear-gradient(135deg,#ef4444,#b91c1c)}
.kpi.pink{background:linear-gradient(135deg,#ec4899,#be185d)}
.kpi .val{font-size:22px;font-weight:800;display:block}
.kpi .lbl{font-size:10px;text-transform:uppercase;letter-spacing:1px;opacity:.9}
.charts-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px}
@media(max-width:900px){.charts-grid{grid-template-columns:1fr}}
.chart-box{background:#fff;border-radius:12px;padding:15px 20px;box-shadow:0 2px 8px rgba(255,107,53,.06)}
.chart-box h3{font-size:14px;color:#1e293b;margin-bottom:10px}
.chart-container{position:relative;height:320px}
table{width:100%;border-collapse:collapse;font-size:12px}
thead th{background:#1e293b;color:#fff;padding:9px 8px;text-align:left;font-weight:600;position:sticky;top:0;z-index:2}
tbody td{padding:8px;border-bottom:1px solid #fffbeb}
tbody tr:nth-child(even){background:#fffbeb}
tbody tr:hover{background:#fed7aa}
.num{text-align:right;font-variant-numeric:tabular-nums}
.tag{display:inline-block;padding:3px 10px;border-radius:10px;font-size:10px;font-weight:700;white-space:nowrap}
.tag.pendiente{background:#fef3c7;color:#92400e}
.tag.asignado{background:#dbeafe;color:#1e40af}
.tag.en_compra{background:#fef3c7;color:#78350f}
.tag.en_camino{background:#cffafe;color:#155e75}
.tag.entregado{background:#d1fae5;color:#065f46}
.tag.cancelado{background:#fee2e2;color:#991b1b}
.tag.urgente{background:#fee2e2;color:#991b1b;animation:pulse 1.5s infinite}
.tag.alta{background:#fed7aa;color:#7c2d12}
.tag.normal{background:#f1f5f9;color:#475569}
.tag.baja{background:#e2e8f0;color:#64748b}
.tag.pagado{background:#d1fae5;color:#065f46}
.tag.parcial{background:#fef3c7;color:#92400e}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.55}}
.table-wrapper{max-height:600px;overflow:auto;border:1px solid #fed7aa;border-radius:10px}
.search-box{width:100%;padding:10px 14px;border:2px solid #fed7aa;border-radius:10px;font-size:13px;margin-bottom:10px;background:#fffbeb;font-family:inherit}
.empty{text-align:center;padding:40px;color:#94a3b8;font-size:14px}
footer{background:#1e293b;color:#fff;text-align:center;padding:20px;border-radius:14px;font-size:12px;margin-top:10px;border-top:4px solid #fbbf24}
.toast{position:fixed;bottom:25px;right:25px;background:#10b981;color:#fff;padding:14px 22px;border-radius:10px;box-shadow:0 8px 25px rgba(0,0,0,.2);font-size:13px;font-weight:600;opacity:0;transform:translateY(20px);transition:all .3s;z-index:9999;pointer-events:none;max-width:340px}
.toast.show{opacity:1;transform:translateY(0)}
.toast.error{background:#ef4444}
.toast.info{background:#ff6b35}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(30,41,59,.7);z-index:1000;justify-content:center;align-items:center;padding:20px}
.modal-overlay.show{display:flex}
.modal{background:#fff;border-radius:14px;max-width:720px;width:100%;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.3)}
.modal.modal-sm{max-width:520px}
.modal-header{background:#1e293b;color:#fff;padding:18px 25px;display:flex;justify-content:space-between;align-items:center;border-bottom:4px solid #ff6b35}
.modal-header h3{font-size:16px}
.modal-close{background:none;border:none;color:#fff;font-size:22px;cursor:pointer;padding:0;width:30px;height:30px;border-radius:6px}
.modal-body{padding:25px}
.modal-footer{padding:15px 25px;background:#fffbeb;display:flex;justify-content:flex-end;gap:10px;border-top:1px solid #fed7aa;flex-wrap:wrap}
.chip-item{display:inline-flex;align-items:center;gap:8px;background:#fed7aa;padding:6px 12px;border-radius:20px;margin:4px 4px 4px 0;font-size:12px;font-weight:600;color:#7c2d12}
.chip-item button{background:none;border:none;color:#dc2626;cursor:pointer;font-size:16px;line-height:1}
@media(max-width:768px){
    body{padding:8px}
    header{padding:18px 16px}
    .header-top{flex-direction:column;align-items:stretch}
    .user-info-text{display:none}
    .panel{padding:14px 15px}
    .form-grid{grid-template-columns:1fr}
    .form-group input,.form-group select{font-size:16px;padding:11px 12px}
    .form-actions{flex-direction:column}
    .form-actions .btn{width:100%;justify-content:center;padding:13px}
    .kpis{grid-template-columns:repeat(2,1fr)}
    .charts-grid{grid-template-columns:1fr}
    .table-wrapper{max-height:none;overflow:visible;border:none}
    #tablaPedidos thead,#tablaClientes thead,#tablaRepartidores thead{display:none}
    #tablaPedidos tbody tr,#tablaClientes tbody tr,#tablaRepartidores tbody tr{display:block;background:#fff;border:1px solid #fed7aa;border-left:4px solid #ff6b35;border-radius:10px;padding:12px 14px;margin-bottom:10px}
    #tablaPedidos tbody td,#tablaClientes tbody td,#tablaRepartidores tbody td{display:flex;justify-content:space-between;padding:7px 0;border-bottom:1px dashed #fffbeb;text-align:right!important;font-size:13px}
    #tablaPedidos tbody td::before,#tablaClientes tbody td::before,#tablaRepartidores tbody td::before{content:attr(data-label);font-weight:700;font-size:10px;color:#64748b;text-transform:uppercase;text-align:left}
    .toast{left:12px;right:12px;bottom:12px}
}
</style>
</head>
<body>
<div class="container">

<header>
    <div class="header-top">
        <div class="header-brand">
            <div class="logo-box">
                <img src="assets/logo.png" alt="TeloTengo" style="width:100%;height:100%;object-fit:contain;padding:5px;" onerror="this.replaceWith(document.createTextNode('🛵'))">
            </div>
            <div>
                <span class="company-name">TELOTENGO</span>
                <span class="dept-label">Delivery de Mandados</span>
                <h1>🛵 Sistema de Pedidos y Repartos v<?=APP_VERSION?></h1>
            </div>
        </div>
        <div class="header-meta">
            <span class="meta-tag" style="background:#10b981;border-color:#10b981;">🟢 En línea</span>
            <span class="meta-tag" id="fecha-hoy">📅 —</span>
            <div class="user-menu" onclick="toggleUserMenu(event)">
                <div class="user-avatar" id="userAvatar">?</div>
                <div class="user-info-text">
                    <span class="name" id="userNameHeader">—</span>
                    <span class="role" id="userRoleHeader">—</span>
                </div>
                <div class="user-dropdown" id="userDropdown" onclick="event.stopPropagation()">
                    <div class="user-dropdown-item" onclick="cambiarMiPassword()">🔑 Cambiar mi contraseña</div>
                    <?php if ($permisos['admin']): ?>
                        <div class="user-dropdown-item" onclick="abrirGestionUsuarios()">👥 Gestionar usuarios</div>
                        <div class="user-dropdown-item" onclick="verAuditoria()">📜 Ver auditoría</div>
                    <?php endif; ?>
                    <div class="user-dropdown-divider"></div>
                    <div class="user-dropdown-item danger" onclick="cerrarSesion()">🚪 Cerrar sesión</div>
                </div>
            </div>
        </div>
    </div>
    <div class="stats">
        <span id="statPedidos">0 pedidos</span>
        <span id="statPendientes">0 pendientes</span>
        <span id="statCurso">0 en curso</span>
        <span id="statHoy">0 entregados hoy</span>
        <span id="statIngresos">$0.00 hoy</span>
    </div>
</header>

<?php if ($USER['rol'] === 'Administrador'): ?>
<div class="banner-rol admin">✅ Rol <strong>Administrador</strong>: acceso total.</div>
<?php elseif ($USER['rol'] === 'Coordinador'): ?>
<div class="banner-rol coord">✅ Rol <strong>Coordinador</strong>: crear y editar pedidos.</div>
<?php endif; ?>

<!-- NUEVO PEDIDO -->
<?php if ($permisos['crear']): ?>
<div class="panel">
    <h2><span class="title">➕ Nuevo pedido</span><span class="badge-count" id="modoEdicion" style="display:none">EDITANDO</span></h2>
    <form id="formPedido" onsubmit="guardarPedido(event)">
        <div class="form-grid">
            <div class="section-title">👤 Cliente</div>
            <div class="form-group"><label>Nombre *</label><input type="text" id="pClienteNombre" list="listaClientes" required><datalist id="listaClientes"></datalist><input type="hidden" id="pClienteId"></div>
            <div class="form-group"><label>📞 Teléfono</label><input type="text" id="pClienteTelefono"></div>
            <div class="form-group full"><label>📍 Dirección de entrega</label><input type="text" id="pClienteDireccion"></div>
            <div class="form-group"><label>Zona</label>
                <select id="pZonaId" onchange="aplicarTarifaZona()">
                    <option value="">-- Seleccionar --</option>
                </select>
            </div>
            <div class="form-group"><label>Prioridad</label>
                <select id="pPrioridad">
                    <option value="BAJA">🟢 Baja</option>
                    <option value="NORMAL" selected>🔵 Normal</option>
                    <option value="ALTA">🟠 Alta</option>
                    <option value="URGENTE">🔴 Urgente</option>
                </select>
            </div>

            <div class="section-title">🛒 Pedido</div>
            <div class="form-group"><label>Comercio</label>
                <select id="pComercioId" onchange="actualizarComercioNombre()">
                    <option value="">-- A elegir --</option>
                </select>
            </div>
            <div class="form-group full"><label>Descripción *</label>
                <textarea id="pDescripcion" rows="3" placeholder="Ej: 2kg harina PAN, 1 cartón huevos, 1 litro aceite..." required></textarea>
            </div>
            <div class="form-group full"><label>Notas adicionales</label><input type="text" id="pNotas"></div>

            <div class="section-title">📦 Detalle de productos (opcional)</div>
            <div class="form-group full">
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <input type="text" id="itDesc" placeholder="Descripción" style="flex:3;min-width:180px;padding:8px;border:2px solid #fed7aa;border-radius:8px;background:#fffbeb">
                    <input type="number" id="itCant" placeholder="Cant." value="1" step="0.01" min="0.01" style="width:80px;padding:8px;border:2px solid #fed7aa;border-radius:8px;background:#fffbeb">
                    <input type="number" id="itPrecio" placeholder="Precio" value="0" step="0.01" min="0" style="width:100px;padding:8px;border:2px solid #fed7aa;border-radius:8px;background:#fffbeb">
                    <button type="button" class="btn btn-primary" onclick="agregarItem()">➕ Agregar</button>
                </div>
                <div id="listaItems" style="margin-top:10px"></div>
            </div>

            <div class="section-title">💵 Costos</div>
            <div class="form-group"><label>Productos ($)</label><input type="number" id="pSubtotal" step="0.01" min="0" value="0" oninput="recalcTotal()"></div>
            <div class="form-group"><label>Servicio ($)</label><input type="number" id="pServicio" step="0.01" min="0" value="0" oninput="recalcTotal()"></div>
            <div class="form-group"><label>Extra ($)</label><input type="number" id="pExtra" step="0.01" min="0" value="0" oninput="recalcTotal()"></div>
            <div class="form-group"><label>Total ($)</label><input type="text" id="pTotal" readonly style="background:#fed7aa;color:#7c2d12;font-weight:800" value="0.00"></div>

            <div class="section-title">🛵 Asignación</div>
            <div class="form-group"><label>Repartidor</label>
                <select id="pRepartidorId" onchange="actualizarRepartidorNombre()">
                    <option value="">-- Sin asignar --</option>
                </select>
            </div>
            <div class="form-group"><label>Estado</label>
                <select id="pEstado">
                    <option value="PENDIENTE">⏳ Pendiente</option>
                    <option value="ASIGNADO">🛵 Asignado</option>
                    <option value="EN_COMPRA">🛒 En compra</option>
                    <option value="EN_CAMINO">🚀 En camino</option>
                    <option value="ENTREGADO">✅ Entregado</option>
                    <option value="CANCELADO">❌ Cancelado</option>
                </select>
            </div>
            <div class="form-group"><label>💳 Método de pago</label>
                <select id="pMetodo">
                    <option value="">-- Sin especificar --</option>
                    <option value="EFECTIVO">💵 Efectivo</option>
                    <option value="TRANSFERENCIA">🏦 Transferencia</option>
                    <option value="PAGO_MOVIL">📱 Pago móvil</option>
                    <option value="PUNTO">💳 Punto</option>
                    <option value="ZELLE">💸 Zelle</option>
                    <option value="BINANCE">🪙 Binance</option>
                    <option value="OTRO">Otro</option>
                </select>
            </div>
            <div class="form-group"><label>Estado pago</label>
                <select id="pEstadoPago">
                    <option value="PENDIENTE">⏳ Pendiente</option>
                    <option value="PARCIAL">⚡ Parcial</option>
                    <option value="PAGADO">✅ Pagado</option>
                </select>
            </div>
            <div class="form-group"><label>Monto pagado ($)</label><input type="number" id="pPagoMonto" step="0.01" min="0" value="0"></div>
            <div class="form-group"><label>Referencia</label><input type="text" id="pPagoRef" placeholder="Ej: 123456"></div>
            <div class="form-group"><label>Banco</label><input type="text" id="pPagoBanco" placeholder="Ej: Banesco"></div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-success" id="btnGuardar">💾 Guardar pedido</button>
            <button type="button" class="btn btn-outline" onclick="cancelarEdicion()" id="btnCancelar" style="display:none">✖ Cancelar</button>
            <button type="button" class="btn btn-outline" onclick="limpiarFormulario()">🧹 Limpiar</button>
        </div>
    </form>
</div>
<?php endif; ?>

<!-- KPIs -->
<div class="panel">
    <h2>📊 Indicadores del día</h2>
    <div class="kpis" id="kpis"></div>
</div>

<!-- LISTA DE PEDIDOS -->
<div class="panel">
    <h2>
        <span class="title">📋 Pedidos</span><span class="badge-count" id="countPedidos">0</span>
        <div class="header-actions">
            <select id="filtroEstado" onchange="renderPedidos()" style="padding:6px 12px;border:2px solid #fed7aa;border-radius:8px;background:#fffbeb">
                <option value="">Todos</option>
                <option value="PENDIENTE">⏳ Pendientes</option>
                <option value="ASIGNADO">🛵 Asignados</option>
                <option value="EN_COMPRA">🛒 En compra</option>
                <option value="EN_CAMINO">🚀 En camino</option>
                <option value="ENTREGADO">✅ Entregados</option>
                <option value="CANCELADO">❌ Cancelados</option>
            </select>
            <button class="btn btn-outline btn-sm" onclick="cargarPedidos()">🔄 Refrescar</button>
        </div>
    </h2>
    <input type="text" class="search-box" id="searchPedidos" placeholder="🔍 Buscar por código, cliente o teléfono..." oninput="renderPedidos()">
    <div class="table-wrapper">
        <table id="tablaPedidos">
            <thead><tr>
                <th>Código</th><th>Fecha</th><th>Cliente</th><th>Zona</th><th>Comercio</th>
                <th>Repartidor</th><th>Estado</th><th>Pago</th>
                <th class="num">Total</th><th class="num">Comisión</th><th style="text-align:center">Acciones</th>
            </tr></thead>
            <tbody id="tbodyPedidos"></tbody>
        </table>
    </div>
</div>

<!-- CAJA -->
<div class="panel">
    <h2><span class="title">💰 Cierre de caja</span>
        <div class="header-actions">
            <input type="date" id="cajaFecha" onchange="renderCajaDia()" style="padding:6px 12px;border:2px solid #fed7aa;border-radius:8px;background:#fffbeb">
            <button class="btn btn-outline btn-sm" onclick="document.getElementById('cajaFecha').value=hoyISO();renderCajaDia()">Hoy</button>
            <?php if ($permisos['editar']): ?>
                <button class="btn btn-success btn-sm" onclick="cerrarCajaDia()">🔒 Cerrar caja</button>
            <?php endif; ?>
        </div>
    </h2>
    <div id="cajaResumen"></div>
</div>

<!-- GRÁFICOS -->
<div class="charts-grid">
    <div class="chart-box"><h3>Pedidos últimos 14 días</h3><div class="chart-container"><canvas id="chartPedidos"></canvas></div></div>
    <div class="chart-box"><h3>Top repartidores</h3><div class="chart-container"><canvas id="chartRepartidores"></canvas></div></div>
</div>

<!-- REPARTIDORES -->
<div class="panel">
    <h2><span class="title">🛵 Repartidores</span><span class="badge-count" id="countRepartidores">0</span>
        <div class="header-actions">
            <?php if ($permisos['editar']): ?><button class="btn btn-primary btn-sm" onclick="abrirModalRepartidor()">➕ Nuevo</button><?php endif; ?>
        </div>
    </h2>
    <div class="table-wrapper" style="max-height:400px">
        <table id="tablaRepartidores">
            <thead><tr><th>Nombre</th><th>Usuario</th><th>📞</th><th>Vehículo</th><th>Placa</th><th class="num">Comisión %</th><th>Estado</th><th style="text-align:center">Acciones</th></tr></thead>
            <tbody id="tbodyRepartidores"></tbody>
        </table>
    </div>
</div>

<!-- CLIENTES -->
<div class="panel">
    <h2><span class="title">👤 Clientes</span><span class="badge-count" id="countClientes">0</span>
        <div class="header-actions">
            <?php if ($permisos['crear']): ?><button class="btn btn-primary btn-sm" onclick="abrirModalCliente()">➕ Nuevo</button><?php endif; ?>
        </div>
    </h2>
    <input type="text" class="search-box" id="searchClientes" placeholder="🔍 Buscar..." oninput="renderClientes()">
    <div class="table-wrapper" style="max-height:400px">
        <table id="tablaClientes">
            <thead><tr><th>Nombre</th><th>📞</th><th>📍 Dirección</th><th>Zona</th><th style="text-align:center">Acciones</th></tr></thead>
            <tbody id="tbodyClientes"></tbody>
        </table>
    </div>
</div>

<!-- COMERCIOS -->
<div class="panel">
    <h2><span class="title">🏪 Comercios</span><span class="badge-count" id="countComercios">0</span>
        <div class="header-actions">
            <?php if ($permisos['editar']): ?><button class="btn btn-primary btn-sm" onclick="abrirModalComercio()">➕ Nuevo</button><?php endif; ?>
        </div>
    </h2>
    <div class="table-wrapper" style="max-height:400px">
        <table id="tablaComercios">
            <thead><tr><th>Nombre</th><th>Categoría</th><th>Dirección</th><th>📞</th><th>Horario</th><th style="text-align:center">Acciones</th></tr></thead>
            <tbody id="tbodyComercios"></tbody>
        </table>
    </div>
</div>

<!-- ZONAS -->
<div class="panel">
    <h2><span class="title">🗺️ Zonas y tarifas</span><span class="badge-count" id="countZonas">0</span>
        <div class="header-actions">
            <?php if ($permisos['editar']): ?><button class="btn btn-primary btn-sm" onclick="abrirModalZona()">➕ Nueva</button><?php endif; ?>
        </div>
    </h2>
    <div class="table-wrapper" style="max-height:400px">
        <table id="tablaZonas">
            <thead><tr><th>Zona</th><th class="num">Tarifa base</th><th>Descripción</th><th>Estado</th><th style="text-align:center">Acciones</th></tr></thead>
            <tbody id="tbodyZonas"></tbody>
        </table>
    </div>
</div>

<footer>
    <div><strong>TELOTENGO</strong> · Lo que necesites, lo tenemos · <span id="year"></span></div>
    <div style="margin-top:6px;font-size:11px;opacity:.75">v<?=APP_VERSION?></div>
</footer>
</div>

<!-- MODALES -->
<div class="toast" id="toast"></div>

<div class="modal-overlay" id="modalConfirm">
    <div class="modal modal-sm">
        <div class="modal-header"><h3 id="modalTitle">Confirmar</h3><button class="modal-close" onclick="cerrarModal()">×</button></div>
        <div class="modal-body"><p id="modalMensaje"></p></div>
        <div class="modal-footer"><button class="btn btn-outline" onclick="cerrarModal()">Cancelar</button><button class="btn btn-danger" id="modalConfirmBtn">Confirmar</button></div>
    </div>
</div>

<div class="modal-overlay" id="modalCliente"><div class="modal modal-sm">
    <div class="modal-header"><h3 id="modalClienteTitulo">Cliente</h3><button class="modal-close" onclick="cerrarModalById('modalCliente')">×</button></div>
    <div class="modal-body">
        <input type="hidden" id="cliId">
        <div class="form-grid" style="grid-template-columns:1fr 1fr">
            <div class="form-group full"><label>Nombre *</label><input type="text" id="cliNombre"></div>
            <div class="form-group"><label>📞 Teléfono</label><input type="text" id="cliTelefono"></div>
            <div class="form-group"><label>📧 Email</label><input type="email" id="cliEmail"></div>
            <div class="form-group full"><label>📍 Dirección</label><input type="text" id="cliDireccion"></div>
            <div class="form-group full"><label>Zona</label><select id="cliZonaId"><option value="">-- Ninguna --</option></select></div>
            <div class="form-group full"><label>Notas</label><input type="text" id="cliNotas"></div>
            <div class="form-group full"><label><input type="checkbox" id="cliActivo" checked> Activo</label></div>
        </div>
    </div>
    <div class="modal-footer"><button class="btn btn-outline" onclick="cerrarModalById('modalCliente')">Cancelar</button><button class="btn btn-primary" onclick="guardarClienteModal()">💾 Guardar</button></div>
</div></div>

<div class="modal-overlay" id="modalRepartidor"><div class="modal modal-sm">
    <div class="modal-header"><h3 id="modalRepartidorTitulo">Repartidor</h3><button class="modal-close" onclick="cerrarModalById('modalRepartidor')">×</button></div>
    <div class="modal-body">
        <input type="hidden" id="repId">
        <div class="form-grid" style="grid-template-columns:1fr 1fr">
            <div class="form-group full"><label>Nombre *</label><input type="text" id="repNombre"></div>
            <div class="form-group"><label>Usuario (login)</label><input type="text" id="repUsuario"></div>
            <div class="form-group"><label>Contraseña</label><input type="text" id="repPassword" placeholder="repartidor2026"></div>
            <div class="form-group"><label>Cédula</label><input type="text" id="repCedula"></div>
            <div class="form-group"><label>📞 Teléfono *</label><input type="text" id="repTelefono"></div>
            <div class="form-group"><label>Vehículo</label>
                <select id="repVehiculo"><option>MOTO</option><option>CARRO</option><option>BICICLETA</option><option>A_PIE</option></select>
            </div>
            <div class="form-group"><label>Placa</label><input type="text" id="repPlaca"></div>
            <div class="form-group"><label>Comisión (%)</label><input type="number" id="repComision" step="0.01" min="0" max="100" value="15"></div>
            <div class="form-group full"><label><input type="checkbox" id="repActivo" checked> Activo</label></div>
            <div class="form-group full"><label><input type="checkbox" id="repEnServicio" checked> En servicio (disponible)</label></div>
        </div>
    </div>
    <div class="modal-footer"><button class="btn btn-outline" onclick="cerrarModalById('modalRepartidor')">Cancelar</button><button class="btn btn-primary" onclick="guardarRepartidorModal()">💾 Guardar</button></div>
</div></div>

<div class="modal-overlay" id="modalComercio"><div class="modal modal-sm">
    <div class="modal-header"><h3 id="modalComercioTitulo">Comercio</h3><button class="modal-close" onclick="cerrarModalById('modalComercio')">×</button></div>
    <div class="modal-body">
        <input type="hidden" id="comId">
        <div class="form-grid" style="grid-template-columns:1fr 1fr">
            <div class="form-group full"><label>Nombre *</label><input type="text" id="comNombre"></div>
            <div class="form-group"><label>Categoría</label>
                <select id="comCategoria">
                    <option>Mercado</option><option>Ferretería</option><option>Farmacia</option>
                    <option>Panadería</option><option>Supermercado</option><option>Ropa</option>
                    <option>Calzado</option><option>Bodegón</option><option>Comida</option>
                    <option>Otros</option>
                </select>
            </div>
            <div class="form-group"><label>📞 Teléfono</label><input type="text" id="comTelefono"></div>
            <div class="form-group full"><label>Dirección</label><input type="text" id="comDireccion"></div>
            <div class="form-group full"><label>Horario</label><input type="text" id="comHorario" placeholder="Ej: L-V 8-18"></div>
            <div class="form-group full"><label><input type="checkbox" id="comActivo" checked> Activo</label></div>
        </div>
    </div>
    <div class="modal-footer"><button class="btn btn-outline" onclick="cerrarModalById('modalComercio')">Cancelar</button><button class="btn btn-primary" onclick="guardarComercioModal()">💾 Guardar</button></div>
</div></div>

<div class="modal-overlay" id="modalZona"><div class="modal modal-sm">
    <div class="modal-header"><h3 id="modalZonaTitulo">Zona</h3><button class="modal-close" onclick="cerrarModalById('modalZona')">×</button></div>
    <div class="modal-body">
        <input type="hidden" id="zonId">
        <div class="form-grid">
            <div class="form-group full"><label>Nombre *</label><input type="text" id="zonNombre"></div>
            <div class="form-group full"><label>Tarifa base ($)</label><input type="number" id="zonTarifa" step="0.01" min="0" value="0"></div>
            <div class="form-group full"><label>Descripción</label><input type="text" id="zonDescripcion"></div>
            <div class="form-group full"><label><input type="checkbox" id="zonActiva" checked> Activa</label></div>
        </div>
    </div>
    <div class="modal-footer"><button class="btn btn-outline" onclick="cerrarModalById('modalZona')">Cancelar</button><button class="btn btn-primary" onclick="guardarZonaModal()">💾 Guardar</button></div>
</div></div>

<script>
const USUARIO_ACTUAL = <?= json_encode($userSafe, JSON_UNESCAPED_UNICODE) ?>;
const CSRF_TOKEN     = <?= json_encode($csrf) ?>;
let   PEDIDOS        = <?= json_encode($pedidosIniciales, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
let   REPARTIDORES   = <?= json_encode($repartidoresIniciales, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
let   CLIENTES       = <?= json_encode($clientesIniciales, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
let   COMERCIOS      = <?= json_encode($comerciosIniciales, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
let   ZONAS          = <?= json_encode($zonasIniciales, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
const PERMISOS       = <?= json_encode($permisos, JSON_UNESCAPED_UNICODE) ?>;
const API = '<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>?api=1';

async function apiCall(action, payload = {}) {
    const r = await fetch(API, { method: 'POST', headers: {'Content-Type':'application/json'},
        body: JSON.stringify({ action, csrf: CSRF_TOKEN, ...payload }) });
    const j = await r.json().catch(()=>({}));
    if (!r.ok || j.error) throw new Error(j.error || ('HTTP '+r.status));
    return j;
}
function esc(s){ return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
function hoyISO(){ const d=new Date(); return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0'); }
function fmtMoney(n){ return '$'+(parseFloat(n)||0).toFixed(2); }
function mostrarToast(msg,tipo='success'){
    const t=document.getElementById('toast'); t.textContent=msg;
    t.className='toast show '+(tipo!=='success'?tipo:'');
    setTimeout(()=>t.className='toast '+(tipo!=='success'?tipo:''),3000);
}
function abrirModalById(id){ document.getElementById(id).classList.add('show'); }
function cerrarModalById(id){ document.getElementById(id).classList.remove('show'); }
function toggleUserMenu(e){ e.stopPropagation(); document.getElementById('userDropdown').classList.toggle('show'); }
document.addEventListener('click', () => document.getElementById('userDropdown').classList.remove('show'));
function abrirModal(t,m,cb){
    document.getElementById('modalTitle').textContent=t;
    document.getElementById('modalMensaje').textContent=m;
    document.getElementById('modalConfirmBtn').onclick=()=>{cerrarModal();cb();};
    document.getElementById('modalConfirm').classList.add('show');
}
function cerrarModal(){ document.getElementById('modalConfirm').classList.remove('show'); }

const ESTADO_LABEL = {
    'PENDIENTE':'⏳ Pendiente','ASIGNADO':'🛵 Asignado','EN_COMPRA':'🛒 En compra',
    'EN_CAMINO':'🚀 En camino','ENTREGADO':'✅ Entregado','CANCELADO':'❌ Cancelado'
};
const METODO_LABEL = {'EFECTIVO':'💵','TRANSFERENCIA':'🏦','PAGO_MOVIL':'📱','PUNTO':'💳','ZELLE':'💸','BINANCE':'🪙','OTRO':'Otro'};
let editandoId = null;
let ITEMS_TMP = [];
let charts = {};

function cerrarSesion(){ abrirModal('Cerrar sesión','¿Está seguro?',()=>{ window.location = '<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>?action=logout'; }); }
function actualizarHeaderUsuario(){
    document.getElementById('userNameHeader').textContent = USUARIO_ACTUAL.nombre;
    document.getElementById('userRoleHeader').textContent = USUARIO_ACTUAL.rol;
    document.getElementById('userAvatar').textContent = USUARIO_ACTUAL.nombre.charAt(0).toUpperCase();
}
async function cambiarMiPassword(){
    document.getElementById('userDropdown').classList.remove('show');
    const actual=prompt('Contraseña actual:'); if(!actual) return;
    const nueva=prompt('Nueva (mín. 6):'); if(!nueva||nueva.length<6) return mostrarToast('⚠ Corta','error');
    try{ await apiCall('user_change_my_password',{actual,nueva}); mostrarToast('✅ Actualizada'); }
    catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
async function abrirGestionUsuarios(){
    document.getElementById('userDropdown').classList.remove('show');
    if(!PERMISOS.admin) return mostrarToast('🚫 Solo admin','error');
    let users;
    try{ users=(await apiCall('users_list')).usuarios; }catch(e){ return mostrarToast('❌ '+e.message,'error'); }
    const lista=users.map(u=>`${u.activo==1?'✅':'🚫'} ${u.usuario} · ${u.nombre} · ${u.rol}`).join('\n');
    const op=prompt(`👥 USUARIOS\n\n${lista}\n\n[N] Nuevo · [C] Cambiar pass · [A] Activ/Desac · [E] Eliminar`);
    if(!op) return;
    const o=op.toUpperCase().trim();
    try{
        if(o==='N'){
            const u=prompt('Usuario:'); if(!u) return;
            const n=prompt('Nombre:')||u;
            const r=prompt('Rol (Administrador/Coordinador):','Coordinador')||'Coordinador';
            const p=prompt('Contraseña:'); if(!p||p.length<6) return;
            await apiCall('user_create',{usuario:u,nombre:n,rol:r,password:p}); mostrarToast('✅ Creado');
        } else if(o==='C'){
            const u=prompt('Usuario:'); if(!u) return;
            const f=users.find(x=>x.usuario.toLowerCase()===u.toLowerCase()); if(!f) return;
            const p=prompt('Nueva contraseña:'); if(!p||p.length<6) return;
            await apiCall('user_password',{id:f.id,password:p}); mostrarToast('✅');
        } else if(o==='A'){
            const u=prompt('Usuario:'); if(!u) return;
            const f=users.find(x=>x.usuario.toLowerCase()===u.toLowerCase()); if(!f) return;
            const res=await apiCall('user_toggle',{id:f.id}); mostrarToast(res.activo?'✅ Activado':'🚫 Desactivado');
        } else if(o==='E'){
            const u=prompt('Usuario:'); if(!u) return;
            const f=users.find(x=>x.usuario.toLowerCase()===u.toLowerCase()); if(!f) return;
            await apiCall('user_delete',{id:f.id}); mostrarToast('🗑');
        }
    }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
async function verAuditoria(){
    document.getElementById('userDropdown').classList.remove('show');
    if(!PERMISOS.admin) return;
    try{
        const {auditoria}=await apiCall('audit_list',{limit:300});
        const lineas = auditoria.map(a=>`${a.fecha} · ${a.usuario||'?'} · ${a.accion}`).join('\n');
        prompt('📜 AUDITORÍA:', lineas.slice(0,6000));
    }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}

/* ── ITEMS PEDIDO ── */
function agregarItem(){
    const d = document.getElementById('itDesc').value.trim();
    if(!d) return mostrarToast('⚠ Descripción obligatoria','error');
    const c = parseFloat(document.getElementById('itCant').value)||1;
    const p = parseFloat(document.getElementById('itPrecio').value)||0;
    ITEMS_TMP.push({descripcion:d,cantidad:c,precio_unitario:p,subtotal:c*p});
    document.getElementById('itDesc').value='';
    document.getElementById('itCant').value=1;
    document.getElementById('itPrecio').value=0;
    renderItems();
    recalcTotalDesdeItems();
}
function quitarItem(i){ ITEMS_TMP.splice(i,1); renderItems(); recalcTotalDesdeItems(); }
function renderItems(){
    const c = document.getElementById('listaItems'); if(!c) return;
    c.innerHTML = ITEMS_TMP.map((it,i)=>`
        <span class="chip-item">📦 ${esc(it.descripcion)} · ${it.cantidad} × ${fmtMoney(it.precio_unitario)} = ${fmtMoney(it.subtotal)}
            <button type="button" onclick="quitarItem(${i})">×</button>
        </span>`).join('');
}
function recalcTotalDesdeItems(){
    const sub = ITEMS_TMP.reduce((s,it)=>s+it.subtotal,0);
    if (sub > 0) document.getElementById('pSubtotal').value = sub.toFixed(2);
    recalcTotal();
}
function recalcTotal(){
    const s = parseFloat(document.getElementById('pSubtotal').value)||0;
    const sv = parseFloat(document.getElementById('pServicio').value)||0;
    const ex = parseFloat(document.getElementById('pExtra').value)||0;
    document.getElementById('pTotal').value = (s+sv+ex).toFixed(2);
}
function aplicarTarifaZona(){
    const zid = document.getElementById('pZonaId').value;
    const z = ZONAS.find(x=>x.id==zid);
    if(z) document.getElementById('pServicio').value = parseFloat(z.tarifaBase).toFixed(2);
    recalcTotal();
}
function actualizarComercioNombre(){}
function actualizarRepartidorNombre(){}

/* ── GUARDAR PEDIDO ── */
async function guardarPedido(e){
    e.preventDefault();
    const comercio = COMERCIOS.find(c=>c.id==document.getElementById('pComercioId').value);
    const rep = REPARTIDORES.find(r=>r.id==document.getElementById('pRepartidorId').value);
    const p = {
        id: editandoId || 0,
        cliente_id: parseInt(document.getElementById('pClienteId').value)||null,
        cliente_nombre: document.getElementById('pClienteNombre').value.trim(),
        cliente_telefono: document.getElementById('pClienteTelefono').value.trim(),
        cliente_direccion: document.getElementById('pClienteDireccion').value.trim(),
        zona_id: parseInt(document.getElementById('pZonaId').value)||null,
        zona_nombre: (ZONAS.find(z=>z.id==document.getElementById('pZonaId').value)||{}).nombre || '',
        comercio_id: parseInt(document.getElementById('pComercioId').value)||null,
        comercio_nombre: comercio ? comercio.nombre : '',
        comercio_direccion: comercio ? (comercio.direccion||'') : '',
        repartidor_id: parseInt(document.getElementById('pRepartidorId').value)||null,
        repartidor_nombre: rep ? rep.nombre : '',
        prioridad: document.getElementById('pPrioridad').value,
        estado: document.getElementById('pEstado').value,
        descripcion: document.getElementById('pDescripcion').value.trim(),
        notas: document.getElementById('pNotas').value.trim(),
        subtotal_productos: parseFloat(document.getElementById('pSubtotal').value)||0,
        costo_servicio: parseFloat(document.getElementById('pServicio').value)||0,
        costo_extra: parseFloat(document.getElementById('pExtra').value)||0,
        comision_pct: rep ? parseFloat(rep.comision_pct) : 15,
        metodo_pago: document.getElementById('pMetodo').value,
        estado_pago: document.getElementById('pEstadoPago').value,
        pago_monto: parseFloat(document.getElementById('pPagoMonto').value)||0,
        pago_referencia: document.getElementById('pPagoRef').value.trim(),
        pago_banco: document.getElementById('pPagoBanco').value.trim(),
        items: ITEMS_TMP,
    };
    if(!p.cliente_nombre || !p.descripcion) return mostrarToast('⚠ Complete cliente y descripción','error');
    try{
        const res = await apiCall('pedido_save',{pedido:p});
        if (editandoId) {
            const idx = PEDIDOS.findIndex(x=>x.id===editandoId);
            if(idx>=0) PEDIDOS[idx] = res.pedido;
            mostrarToast('✏️ Actualizado');
            cancelarEdicion();
        } else {
            PEDIDOS.unshift(res.pedido);
            mostrarToast('✅ Pedido guardado');
        }
        limpiarFormulario();
        renderTodo(); await cargarStats();
    }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
function editarPedido(id){
    const p = PEDIDOS.find(x=>x.id==id); if(!p) return;
    const set=(i,v)=>{ const el=document.getElementById(i); if(el) el.value=v; };
    set('pClienteId', p.cliente_id||''); set('pClienteNombre', p.cliente_nombre);
    set('pClienteTelefono', p.cliente_telefono||''); set('pClienteDireccion', p.cliente_direccion||'');
    set('pZonaId', p.zona_id||''); set('pComercioId', p.comercio_id||'');
    set('pRepartidorId', p.repartidor_id||''); set('pPrioridad', p.prioridad||'NORMAL');
    set('pEstado', p.estado||'PENDIENTE'); set('pDescripcion', p.descripcion||'');
    set('pNotas', p.notas||'');
    set('pSubtotal', p.subtotal_productos||0); set('pServicio', p.costo_servicio||0);
    set('pExtra', p.costo_extra||0); set('pTotal', (p.total_cliente||0).toFixed(2));
    set('pMetodo', p.metodo_pago||''); set('pEstadoPago', p.estado_pago||'PENDIENTE');
    set('pPagoMonto', p.pago_monto||0); set('pPagoRef', p.pago_referencia||''); set('pPagoBanco', p.pago_banco||'');
    editandoId = id;
    document.getElementById('modoEdicion').style.display='inline-block';
    document.getElementById('btnGuardar').innerHTML='💾 Actualizar';
    document.getElementById('btnCancelar').style.display='inline-flex';
    apiCall('pedido_get',{id}).then(r=>{
        ITEMS_TMP = (r.pedido.items||[]).map(it=>({descripcion:it.descripcion,cantidad:parseFloat(it.cantidad),precio_unitario:parseFloat(it.precio_unitario),subtotal:parseFloat(it.subtotal)}));
        renderItems();
    }).catch(()=>{});
    document.querySelector('.panel').scrollIntoView({behavior:'smooth'});
}
function cancelarEdicion(){
    editandoId=null; ITEMS_TMP=[];
    document.getElementById('modoEdicion').style.display='none';
    document.getElementById('btnGuardar').innerHTML='💾 Guardar pedido';
    document.getElementById('btnCancelar').style.display='none';
    limpiarFormulario();
}
function limpiarFormulario(){
    const f = document.getElementById('formPedido'); if(!f) return;
    f.reset();
    ['pClienteId','pPagoRef','pPagoBanco'].forEach(i=>{const e=document.getElementById(i);if(e)e.value='';});
    ['pSubtotal','pServicio','pExtra','pPagoMonto'].forEach(i=>{const e=document.getElementById(i);if(e)e.value=0;});
    document.getElementById('pTotal').value='0.00';
    ITEMS_TMP=[]; renderItems();
}
function eliminarPedido(id){
    abrirModal('Eliminar pedido','¿Está seguro?',async()=>{
        try{ await apiCall('pedido_delete',{id}); PEDIDOS=PEDIDOS.filter(p=>p.id!=id); renderTodo(); mostrarToast('🗑'); }
        catch(e){ mostrarToast('❌ '+e.message,'error'); }
    });
}
async function cambiarEstadoPedido(id, nuevoEstado){
    try{ await apiCall('pedido_estado',{id,estado:nuevoEstado});
        const res = await apiCall('pedido_get',{id});
        const idx = PEDIDOS.findIndex(p=>p.id==id);
        if(idx>=0) PEDIDOS[idx]=res.pedido;
        renderTodo(); mostrarToast('✅ Estado actualizado');
    }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
async function registrarPagoRapido(id){
    const p = PEDIDOS.find(x=>x.id==id); if(!p) return;
    const monto = prompt('Monto a registrar:', (parseFloat(p.total_cliente)-parseFloat(p.pago_monto||0)).toFixed(2));
    if(!monto) return;
    const metodo = prompt('Método (EFECTIVO/TRANSFERENCIA/PAGO_MOVIL/PUNTO/ZELLE/BINANCE):','EFECTIVO');
    if(!metodo) return;
    const ref = prompt('Referencia (opcional):','') || '';
    try{ await apiCall('pago_registrar',{pedido_id:id,metodo,monto:parseFloat(monto),referencia:ref});
        PEDIDOS = (await apiCall('list')).pedidos;
        renderTodo(); mostrarToast('💰 Pago registrado');
    }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}

/* ── RENDER ── */
async function cargarPedidos(){
    try{ PEDIDOS = (await apiCall('list')).pedidos; renderPedidos(); }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
async function cargarStats(){
    try{
        const s = await apiCall('stats');
        document.getElementById('statPedidos').textContent = s.pedidos_hoy + ' pedidos hoy';
        document.getElementById('statPendientes').textContent = s.pendientes + ' pendientes';
        document.getElementById('statCurso').textContent = s.en_curso + ' en curso';
        document.getElementById('statHoy').textContent = s.entregados_hoy + ' entregados';
        document.getElementById('statIngresos').textContent = fmtMoney(s.ingresos_hoy);
        const kpis = [
            {lbl:'Pedidos hoy', val:s.pedidos_hoy, cls:'dark'},
            {lbl:'⏳ Pendientes', val:s.pendientes, cls:'orange'},
            {lbl:'🛵 En curso', val:s.en_curso, cls:'blue'},
            {lbl:'✅ Entregados hoy', val:s.entregados_hoy, cls:'green'},
            {lbl:'💰 Ingresos hoy', val:fmtMoney(s.ingresos_hoy), cls:''},
            {lbl:'💸 Comisiones hoy', val:fmtMoney(s.comisiones_hoy), cls:'pink'},
            {lbl:'🛵 Repartidores ON', val:s.repartidores_on, cls:'teal'},
            {lbl:'👤 Clientes', val:s.clientes_total, cls:''},
            {lbl:'💳 Por cobrar', val:fmtMoney(s.pendiente_pago), cls:'red'},
        ];
        document.getElementById('kpis').innerHTML = kpis.map(k=>`<div class="kpi ${k.cls}"><span class="val">${esc(k.val)}</span><span class="lbl">${k.lbl}</span></div>`).join('');
    }catch(e){}
}
function renderPedidos(){
    const q = (document.getElementById('searchPedidos')?.value || '').toLowerCase();
    const fEst = document.getElementById('filtroEstado')?.value || '';
    let lista = PEDIDOS;
    if (fEst) lista = lista.filter(p=>p.estado===fEst);
    if (q) lista = lista.filter(p=>(p.codigo+' '+p.cliente_nombre+' '+p.cliente_telefono).toLowerCase().includes(q));
    document.getElementById('countPedidos').textContent = PEDIDOS.length;
    document.getElementById('tbodyPedidos').innerHTML = lista.map(p=>{
        const estTag = `<span class="tag ${p.estado.toLowerCase()}">${ESTADO_LABEL[p.estado]||p.estado}</span>`;
        const prioTag = p.prioridad && p.prioridad!=='NORMAL' ? `<span class="tag ${p.prioridad.toLowerCase()}">${p.prioridad}</span>` : '';
        const met = p.metodo_pago ? (METODO_LABEL[p.metodo_pago]||p.metodo_pago) : '—';
        const pagoTag = `<span class="tag ${p.estado_pago.toLowerCase()}">${p.estado_pago}</span>`;
        return `<tr>
            <td data-label="Código"><strong>${esc(p.codigo)}</strong> ${prioTag}</td>
            <td data-label="Fecha">${esc((p.fecha_solicitud||'').slice(0,16))}</td>
            <td data-label="Cliente">${esc(p.cliente_nombre)}<br><small>${esc(p.cliente_telefono)||''}</small></td>
            <td data-label="Zona">${esc(p.zona_nombre)||'—'}</td>
            <td data-label="Comercio">${esc(p.comercio_nombre)||'—'}</td>
            <td data-label="Repartidor">${esc(p.repartidor_nombre)||'—'}</td>
            <td data-label="Estado">${estTag}</td>
            <td data-label="Pago">${met} ${pagoTag}</td>
            <td class="num" data-label="Total"><strong style="color:#ea580c">${fmtMoney(p.total_cliente)}</strong></td>
            <td class="num" data-label="Comisión">${fmtMoney(p.comision_repartidor)}</td>
            <td data-label="Acciones" style="text-align:center;white-space:nowrap">
                ${PERMISOS.editar?`
                    <button class="btn btn-primary btn-sm" onclick="editarPedido(${p.id})" title="Editar">✏️</button>
                    <button class="btn btn-warning btn-sm" onclick="registrarPagoRapido(${p.id})" title="Pago">💰</button>
                    <button class="btn btn-danger btn-sm" onclick="eliminarPedido(${p.id})" title="Eliminar">🗑</button>
                `:''}
            </td>
        </tr>`;
    }).join('') || '<tr><td colspan="11" class="empty">Sin pedidos</td></tr>';
}
function renderRepartidores(){
    document.getElementById('countRepartidores').textContent = REPARTIDORES.length;
    document.getElementById('tbodyRepartidores').innerHTML = REPARTIDORES.map(r=>`
        <tr>
            <td data-label="Nombre"><strong>${esc(r.nombre)}</strong></td>
            <td data-label="Usuario">${esc(r.usuario)||'—'}</td>
            <td data-label="Teléfono">${esc(r.telefono)}</td>
            <td data-label="Vehículo">${esc(r.vehiculo)}</td>
            <td data-label="Placa">${esc(r.placa)||'—'}</td>
            <td class="num" data-label="Comisión">${parseFloat(r.comision_pct).toFixed(2)}%</td>
            <td data-label="Estado">
                <span class="tag ${r.activo?'entregado':'cancelado'}">${r.activo?'Activo':'Inactivo'}</span>
                ${r.en_servicio?'<span class="tag asignado">ON</span>':'<span class="tag baja">OFF</span>'}
            </td>
            <td data-label="Acciones" style="text-align:center;white-space:nowrap">
                ${PERMISOS.editar?`
                    <button class="btn btn-success btn-sm" onclick="setPassRepartidor(${r.id})" title="Contraseña">🔑</button>
                    <button class="btn btn-primary btn-sm" onclick="editarRepartidor(${r.id})">✏️</button>
                    <button class="btn btn-danger btn-sm" onclick="eliminarRepartidor(${r.id})">🗑</button>
                `:''}
            </td>
        </tr>`).join('') || '<tr><td colspan="8" class="empty">Sin repartidores</td></tr>';
}
function renderClientes(){
    const q = (document.getElementById('searchClientes')?.value || '').toLowerCase();
    const lista = q ? CLIENTES.filter(c=>(c.nombre+' '+(c.telefono||'')+' '+(c.direccion||'')).toLowerCase().includes(q)) : CLIENTES;
    document.getElementById('countClientes').textContent = CLIENTES.length;
    document.getElementById('tbodyClientes').innerHTML = lista.map(c=>{
        const z = ZONAS.find(x=>x.id==c.zona_id);
        return `<tr>
            <td data-label="Nombre"><strong>${esc(c.nombre)}</strong></td>
            <td data-label="Teléfono">${esc(c.telefono)||'—'}</td>
            <td data-label="Dirección">${esc(c.direccion)||'—'}</td>
            <td data-label="Zona">${z?esc(z.nombre):'—'}</td>
            <td data-label="Acciones" style="text-align:center;white-space:nowrap">
                ${PERMISOS.editar?`
                    <button class="btn btn-success btn-sm" onclick="setPassCliente(${c.id})" title="Contraseña portal">🔑</button>
                    <button class="btn btn-primary btn-sm" onclick="editarCliente(${c.id})">✏️</button>
                    <button class="btn btn-danger btn-sm" onclick="eliminarCliente(${c.id})">🗑</button>
                `:''}
            </td>
        </tr>`;
    }).join('') || '<tr><td colspan="5" class="empty">Sin clientes</td></tr>';
}
function renderComercios(){
    document.getElementById('countComercios').textContent = COMERCIOS.length;
    document.getElementById('tbodyComercios').innerHTML = COMERCIOS.map(c=>`
        <tr>
            <td data-label="Nombre"><strong>${esc(c.nombre)}</strong></td>
            <td data-label="Categoría">${esc(c.categoria)}</td>
            <td data-label="Dirección">${esc(c.direccion)||'—'}</td>
            <td data-label="Teléfono">${esc(c.telefono)||'—'}</td>
            <td data-label="Horario">${esc(c.horario)||'—'}</td>
            <td data-label="Acciones" style="text-align:center;white-space:nowrap">
                ${PERMISOS.editar?`
                    <button class="btn btn-primary btn-sm" onclick="editarComercio(${c.id})">✏️</button>
                    <button class="btn btn-danger btn-sm" onclick="eliminarComercio(${c.id})">🗑</button>
                `:''}
            </td>
        </tr>`).join('') || '<tr><td colspan="6" class="empty">Sin comercios</td></tr>';
}
function renderZonas(){
    document.getElementById('countZonas').textContent = ZONAS.length;
    document.getElementById('tbodyZonas').innerHTML = ZONAS.map(z=>`
        <tr>
            <td data-label="Zona"><strong>${esc(z.nombre)}</strong></td>
            <td class="num" data-label="Tarifa">${fmtMoney(z.tarifaBase)}</td>
            <td data-label="Descripción">${esc(z.descripcion)||'—'}</td>
            <td data-label="Estado"><span class="tag ${z.activa?'entregado':'cancelado'}">${z.activa?'Activa':'Inactiva'}</span></td>
            <td data-label="Acciones" style="text-align:center;white-space:nowrap">
                ${PERMISOS.editar?`
                    <button class="btn btn-primary btn-sm" onclick="editarZona(${z.id})">✏️</button>
                    <button class="btn btn-danger btn-sm" onclick="eliminarZona(${z.id})">🗑</button>
                `:''}
            </td>
        </tr>`).join('') || '<tr><td colspan="5" class="empty">Sin zonas</td></tr>';
}
function poblarSelects(){
    const zonasOpts = ZONAS.map(z=>`<option value="${z.id}">${esc(z.nombre)} · ${fmtMoney(z.tarifaBase)}</option>`).join('');
    const pz = document.getElementById('pZonaId'); if(pz){ const v=pz.value; pz.innerHTML='<option value="">-- Seleccionar --</option>'+zonasOpts; pz.value=v; }
    const cz = document.getElementById('cliZonaId'); if(cz){ const v=cz.value; cz.innerHTML='<option value="">-- Ninguna --</option>'+zonasOpts; cz.value=v; }
    const comOpts = COMERCIOS.filter(c=>c.activo==1).map(c=>`<option value="${c.id}">${esc(c.nombre)} · ${esc(c.categoria)}</option>`).join('');
    const pc = document.getElementById('pComercioId'); if(pc){ const v=pc.value; pc.innerHTML='<option value="">-- A elegir --</option>'+comOpts; pc.value=v; }
    const repOpts = REPARTIDORES.filter(r=>r.activo==1).map(r=>`<option value="${r.id}">${esc(r.nombre)} (${esc(r.vehiculo)})</option>`).join('');
    const pr = document.getElementById('pRepartidorId'); if(pr){ const v=pr.value; pr.innerHTML='<option value="">-- Sin asignar --</option>'+repOpts; pr.value=v; }
    const dlC = document.getElementById('listaClientes'); if(dlC) dlC.innerHTML = CLIENTES.map(c=>`<option value="${esc(c.nombre)}">${esc(c.telefono||'')}</option>`).join('');
}
function renderKPIs(){}
function renderCharts(){
    if (typeof Chart === 'undefined') return;
    const hoy = new Date(); hoy.setHours(0,0,0,0);
    const map = {};
    for(let i=13;i>=0;i--){ const d=new Date(hoy); d.setDate(d.getDate()-i); map[d.toISOString().split('T')[0]]=0; }
    PEDIDOS.forEach(p=>{ const f=(p.fecha_solicitud||'').slice(0,10); if(map[f]!==undefined) map[f]++; });
    const labels = Object.keys(map).sort();
    if(charts.pedidos) charts.pedidos.destroy();
    charts.pedidos = new Chart(document.getElementById('chartPedidos'), {
        type:'bar',
        data:{ labels:labels.map(l=>l.slice(5)), datasets:[{ label:'Pedidos', data:labels.map(l=>map[l]), backgroundColor:'#ff6b35', borderRadius:6 }] },
        options:{ responsive:true, maintainAspectRatio:false, plugins:{legend:{display:false}}, scales:{y:{beginAtZero:true,ticks:{stepSize:1}}} }
    });
    const porRep = {};
    PEDIDOS.forEach(p=>{ if(p.repartidor_nombre) porRep[p.repartidor_nombre] = (porRep[p.repartidor_nombre]||0)+1; });
    const top = Object.entries(porRep).sort((a,b)=>b[1]-a[1]).slice(0,8);
    if(charts.repartidores) charts.repartidores.destroy();
    charts.repartidores = new Chart(document.getElementById('chartRepartidores'), {
        type:'doughnut',
        data:{ labels:top.map(x=>x[0]), datasets:[{ data:top.map(x=>x[1]), backgroundColor:['#ff6b35','#ea580c','#f59e0b','#10b981','#3b82f6','#8b5cf6','#ec4899','#14b8a6'] }] },
        options:{ responsive:true, maintainAspectRatio:false, plugins:{legend:{position:'right',labels:{boxWidth:12,font:{size:10}}} } }
    });
}
function renderTodo(){
    renderPedidos(); renderRepartidores(); renderClientes(); renderComercios(); renderZonas();
    poblarSelects(); renderKPIs(); renderCharts();
}
async function renderCajaDia(){
    const f = document.getElementById('cajaFecha').value || hoyISO();
    try{
        const r = await apiCall('caja_dia',{fecha:f});
        const t = r.totales;
        document.getElementById('cajaResumen').innerHTML = `
            <div class="kpis">
                <div class="kpi green"><span class="val">${fmtMoney(t.EFECTIVO)}</span><span class="lbl">💵 Efectivo</span></div>
                <div class="kpi blue"><span class="val">${fmtMoney(t.PAGO_MOVIL)}</span><span class="lbl">📱 P.Móvil</span></div>
                <div class="kpi teal"><span class="val">${fmtMoney(t.TRANSFERENCIA)}</span><span class="lbl">🏦 Transf.</span></div>
                <div class="kpi orange"><span class="val">${fmtMoney(t.PUNTO)}</span><span class="lbl">💳 Punto</span></div>
                <div class="kpi pink"><span class="val">${fmtMoney(t.ZELLE)}</span><span class="lbl">💸 Zelle</span></div>
                <div class="kpi dark"><span class="val">${fmtMoney(r.totalGeneral)}</span><span class="lbl">💰 Total</span></div>
                <div class="kpi red"><span class="val">${fmtMoney(r.totalComisiones)}</span><span class="lbl">💸 Comisiones</span></div>
            </div>
            <div style="margin-top:14px;font-size:13px;color:#1e293b;display:flex;gap:20px;flex-wrap:wrap">
                <span>📋 <strong>${r.numPedidos}</strong> pedidos</span>
                <span>✅ <strong>${r.numEntregados}</strong> entregados</span>
                ${r.yaCerrado?'<span style="color:#10b981;font-weight:700">✅ Cerrada</span>':'<span style="color:#f59e0b;font-weight:700">⏳ Abierta</span>'}
            </div>`;
    }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
async function cerrarCajaDia(){
    const f = document.getElementById('cajaFecha').value || hoyISO();
    const nota = prompt('Nota del cierre:','')||'';
    abrirModal('Cerrar caja',`¿Cerrar caja del ${f}?`,async()=>{
        try{ await apiCall('caja_cerrar',{fecha:f,nota}); mostrarToast('✅ Caja cerrada'); renderCajaDia(); }
        catch(e){ mostrarToast('❌ '+e.message,'error'); }
    });
}

/* ── CRUD MODALES ── */
function abrirModalCliente(){
    document.getElementById('modalClienteTitulo').textContent='Nuevo cliente';
    ['cliId','cliNombre','cliTelefono','cliEmail','cliDireccion','cliNotas'].forEach(i=>document.getElementById(i).value='');
    document.getElementById('cliZonaId').value=''; document.getElementById('cliActivo').checked=true;
    abrirModalById('modalCliente');
}
function editarCliente(id){
    const c = CLIENTES.find(x=>x.id==id); if(!c) return;
    document.getElementById('modalClienteTitulo').textContent='Editar cliente';
    document.getElementById('cliId').value=c.id; document.getElementById('cliNombre').value=c.nombre;
    document.getElementById('cliTelefono').value=c.telefono||''; document.getElementById('cliEmail').value=c.email||'';
    document.getElementById('cliDireccion').value=c.direccion||''; document.getElementById('cliZonaId').value=c.zona_id||'';
    document.getElementById('cliNotas').value=c.notas||''; document.getElementById('cliActivo').checked = c.activo==1;
    abrirModalById('modalCliente');
}
async function guardarClienteModal(){
    const c = {
        id: parseInt(document.getElementById('cliId').value)||0,
        nombre: document.getElementById('cliNombre').value.trim(),
        telefono: document.getElementById('cliTelefono').value.trim(),
        email: document.getElementById('cliEmail').value.trim(),
        direccion: document.getElementById('cliDireccion').value.trim(),
        zona_id: parseInt(document.getElementById('cliZonaId').value)||null,
        notas: document.getElementById('cliNotas').value.trim(),
        activo: document.getElementById('cliActivo').checked?1:0
    };
    if(!c.nombre) return mostrarToast('⚠ Nombre obligatorio','error');
    try{ await apiCall('cliente_save',{cliente:c}); CLIENTES=(await apiCall('clientes_list')).clientes; mostrarToast('✅'); cerrarModalById('modalCliente'); renderTodo(); }
    catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
function eliminarCliente(id){ abrirModal('Eliminar cliente','¿Está seguro?',async()=>{
    try{ await apiCall('cliente_delete',{id}); CLIENTES=CLIENTES.filter(x=>x.id!=id); renderTodo(); mostrarToast('🗑'); }
    catch(e){ mostrarToast('❌ '+e.message,'error'); }});
}
async function setPassCliente(id){
    const p = prompt('Contraseña del portal (mín. 4):'); if(!p||p.length<4) return;
    try{ await apiCall('cliente_password',{id,password:p}); mostrarToast('✅ Contraseña asignada'); }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
function abrirModalRepartidor(){
    document.getElementById('modalRepartidorTitulo').textContent='Nuevo repartidor';
    ['repId','repNombre','repUsuario','repCedula','repTelefono','repPlaca'].forEach(i=>document.getElementById(i).value='');
    document.getElementById('repPassword').value='repartidor2026';
    document.getElementById('repVehiculo').value='MOTO';
    document.getElementById('repComision').value=15;
    document.getElementById('repActivo').checked=true; document.getElementById('repEnServicio').checked=true;
    abrirModalById('modalRepartidor');
}
function editarRepartidor(id){
    const r = REPARTIDORES.find(x=>x.id==id); if(!r) return;
    document.getElementById('modalRepartidorTitulo').textContent='Editar repartidor';
    document.getElementById('repId').value=r.id; document.getElementById('repNombre').value=r.nombre;
    document.getElementById('repUsuario').value=r.usuario||''; document.getElementById('repPassword').value='';
    document.getElementById('repCedula').value=r.cedula||''; document.getElementById('repTelefono').value=r.telefono;
    document.getElementById('repVehiculo').value=r.vehiculo; document.getElementById('repPlaca').value=r.placa||'';
    document.getElementById('repComision').value=r.comision_pct;
    document.getElementById('repActivo').checked=r.activo==1; document.getElementById('repEnServicio').checked=r.en_servicio==1;
    abrirModalById('modalRepartidor');
}
async function guardarRepartidorModal(){
    const r = {
        id: parseInt(document.getElementById('repId').value)||0,
        nombre: document.getElementById('repNombre').value.trim(),
        usuario: document.getElementById('repUsuario').value.trim(),
        password: document.getElementById('repPassword').value,
        cedula: document.getElementById('repCedula').value.trim(),
        telefono: document.getElementById('repTelefono').value.trim(),
        vehiculo: document.getElementById('repVehiculo').value,
        placa: document.getElementById('repPlaca').value.trim(),
        comision_pct: parseFloat(document.getElementById('repComision').value)||15,
        activo: document.getElementById('repActivo').checked?1:0,
        en_servicio: document.getElementById('repEnServicio').checked?1:0
    };
    if(!r.nombre||!r.telefono) return mostrarToast('⚠ Nombre y teléfono obligatorios','error');
    try{ await apiCall('repartidor_save',{repartidor:r}); REPARTIDORES=(await apiCall('repartidores_list')).repartidores; mostrarToast('✅'); cerrarModalById('modalRepartidor'); renderTodo(); }
    catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
function eliminarRepartidor(id){ abrirModal('Eliminar repartidor','¿Está seguro?',async()=>{
    try{ await apiCall('repartidor_delete',{id}); REPARTIDORES=REPARTIDORES.filter(x=>x.id!=id); renderTodo(); mostrarToast('🗑'); }
    catch(e){ mostrarToast('❌ '+e.message,'error'); }});
}
async function setPassRepartidor(id){
    const p = prompt('Contraseña (mín. 6):'); if(!p||p.length<6) return;
    try{ await apiCall('repartidor_password',{id,password:p}); mostrarToast('✅'); }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
function abrirModalComercio(){
    document.getElementById('modalComercioTitulo').textContent='Nuevo comercio';
    ['comId','comNombre','comDireccion','comTelefono','comHorario'].forEach(i=>document.getElementById(i).value='');
    document.getElementById('comCategoria').value='Mercado'; document.getElementById('comActivo').checked=true;
    abrirModalById('modalComercio');
}
function editarComercio(id){
    const c = COMERCIOS.find(x=>x.id==id); if(!c) return;
    document.getElementById('modalComercioTitulo').textContent='Editar comercio';
    document.getElementById('comId').value=c.id; document.getElementById('comNombre').value=c.nombre;
    document.getElementById('comCategoria').value=c.categoria; document.getElementById('comDireccion').value=c.direccion||'';
    document.getElementById('comTelefono').value=c.telefono||''; document.getElementById('comHorario').value=c.horario||'';
    document.getElementById('comActivo').checked=c.activo==1;
    abrirModalById('modalComercio');
}
async function guardarComercioModal(){
    const c = {
        id: parseInt(document.getElementById('comId').value)||0,
        nombre: document.getElementById('comNombre').value.trim(),
        categoria: document.getElementById('comCategoria').value,
        direccion: document.getElementById('comDireccion').value.trim(),
        telefono: document.getElementById('comTelefono').value.trim(),
        horario: document.getElementById('comHorario').value.trim(),
        activo: document.getElementById('comActivo').checked?1:0
    };
    if(!c.nombre) return mostrarToast('⚠ Nombre obligatorio','error');
    try{ await apiCall('comercio_save',{comercio:c}); COMERCIOS=(await apiCall('comercios_list')).comercios; mostrarToast('✅'); cerrarModalById('modalComercio'); renderTodo(); }
    catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
function eliminarComercio(id){ abrirModal('Eliminar comercio','¿Está seguro?',async()=>{
    try{ await apiCall('comercio_delete',{id}); COMERCIOS=COMERCIOS.filter(x=>x.id!=id); renderTodo(); mostrarToast('🗑'); }
    catch(e){ mostrarToast('❌ '+e.message,'error'); }});
}
function abrirModalZona(){
    document.getElementById('modalZonaTitulo').textContent='Nueva zona';
    ['zonId','zonNombre','zonDescripcion'].forEach(i=>document.getElementById(i).value='');
    document.getElementById('zonTarifa').value=0; document.getElementById('zonActiva').checked=true;
    abrirModalById('modalZona');
}
function editarZona(id){
    const z = ZONAS.find(x=>x.id==id); if(!z) return;
    document.getElementById('modalZonaTitulo').textContent='Editar zona';
    document.getElementById('zonId').value=z.id; document.getElementById('zonNombre').value=z.nombre;
    document.getElementById('zonTarifa').value=z.tarifaBase; document.getElementById('zonDescripcion').value=z.descripcion||'';
    document.getElementById('zonActiva').checked=z.activa==1;
    abrirModalById('modalZona');
}
async function guardarZonaModal(){
    const z = {
        id: parseInt(document.getElementById('zonId').value)||0,
        nombre: document.getElementById('zonNombre').value.trim(),
        tarifaBase: parseFloat(document.getElementById('zonTarifa').value)||0,
        descripcion: document.getElementById('zonDescripcion').value.trim(),
        activa: document.getElementById('zonActiva').checked?1:0
    };
    if(!z.nombre) return mostrarToast('⚠ Nombre obligatorio','error');
    try{ await apiCall('zona_save',{zona:z}); ZONAS=(await apiCall('zonas_list')).zonas; mostrarToast('✅'); cerrarModalById('modalZona'); renderTodo(); }
    catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
function eliminarZona(id){ abrirModal('Eliminar zona','¿Está seguro?',async()=>{
    try{ await apiCall('zona_delete',{id}); ZONAS=ZONAS.filter(x=>x.id!=id); renderTodo(); mostrarToast('🗑'); }
    catch(e){ mostrarToast('❌ '+e.message,'error'); }});
}

/* ── EVENTOS ── */
document.getElementById('pClienteNombre')?.addEventListener('blur', ()=>{
    const c = CLIENTES.find(x=>x.nombre.toLowerCase()===document.getElementById('pClienteNombre').value.trim().toLowerCase());
    if(!c) return;
    document.getElementById('pClienteId').value=c.id;
    document.getElementById('pClienteTelefono').value=c.telefono||'';
    document.getElementById('pClienteDireccion').value=c.direccion||'';
    if(c.zona_id){ document.getElementById('pZonaId').value=c.zona_id; aplicarTarifaZona(); }
});
document.addEventListener('keydown', e=>{
    if(e.key==='Escape') document.querySelectorAll('.modal-overlay.show').forEach(m=>m.classList.remove('show'));
});
document.addEventListener('DOMContentLoaded', ()=>{
    document.getElementById('fecha-hoy').textContent = '📅 ' + new Date().toLocaleDateString('es-VE');
    document.getElementById('year').textContent = new Date().getFullYear();
    const cf = document.getElementById('cajaFecha'); if(cf) cf.value = hoyISO();
    actualizarHeaderUsuario(); renderTodo(); cargarStats(); renderCajaDia();
});
</script>
</body>
</html>