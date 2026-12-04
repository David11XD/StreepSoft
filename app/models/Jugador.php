<?php
declare(strict_types=1);

/**
 * Jugador - Modelo de jugadores
 * 
 */
class Jugador extends Model
{
    /**
     * Obtener todos los jugadores
     * a
     */

    public function obtenerTodos(): array
    {
        $sql = "
            SELECT * 
            FROM vista_jugadores
            ORDER BY apellidos, nombres
        ";
        
        return $this->query($sql);
    }

    /**
     * Jugadores visibles en la tabla principal de Gestión.
     * Los inactivos se gestionan desde Desactivación y no aparecen aquí.
     * Los retirados se conservan visibles, sin modificar su lógica actual.
     */
    public function obtenerVisiblesGestion(): array
    {
        $sql = "
            SELECT v.*, r.numero_celular AS numero_acudiente
            FROM vista_jugadores v
            LEFT JOIN responsables r ON r.id_responsable = v.id_responsable
            WHERE CAST(LOWER(v.estado) AS BINARY) <> CAST('inactivo' AS BINARY)
            ORDER BY v.apellidos, v.nombres
        ";

        return $this->query($sql);
    }

    /**
     * Obtener un jugador por ID
     */

    public function obtenerPorId(int $id): ?array
    {
        $sql = "
            SELECT
                v.*,
                u.numero_camisa,
                u.talla_camisa,
                u.talla_media
            FROM vista_jugadores v
            LEFT JOIN jugadores j ON j.id_jugadores = v.id_jugadores
            LEFT JOIN uniformes_tallas u ON u.id_uniforme = j.id_uniforme
            WHERE v.id_jugadores = ?
            LIMIT 1
        ";
        
        return $this->queryOne($sql, [$id]);
    }

    /** Datos básicos del jugador para la cabecera de su historial de pagos. */
    public function obtenerParaHistorial(int $id): ?array
    {
        $sql = "
            SELECT
                j.id_jugadores,
                j.nombres,
                j.apellidos,
                j.foto,
                j.iniciales,
                j.estado,
                c.nombre AS categoria
            FROM jugadores j
            LEFT JOIN categorias c ON c.id_categorias = j.id_categorias
            WHERE j.id_jugadores = ?
            LIMIT 1
        ";

        return $this->queryOne($sql, [$id]);
    }

    /**
     * Obtener jugadores por categoría
     * 
     */

    public function obtenerPorCategoria(int $categoriaId): array
    {
        $sql = "
            SELECT * 
            FROM vista_jugadores
            WHERE id_categoria = ?
            ORDER BY apellidos, nombres
        ";
        
        return $this->query($sql, [$categoriaId]);
    }

    /** Reporte de Uniformes: jugadores activos con su número y tallas,
     *  ordenados por categoría (Sub-6, Sub-10, ...) y luego por apellidos. */
    public function obtenerUniformesActivos(): array
    {
        $sql = "
            SELECT
                c.nombre AS categoria,
                j.nombres,
                j.apellidos,
                u.numero_camisa,
                u.talla_camisa,
                u.talla_media
            FROM jugadores j
            LEFT JOIN categorias c ON c.id_categorias = j.id_categorias
            LEFT JOIN uniformes_tallas u ON u.id_uniforme = j.id_uniforme
            WHERE j.estado = 'activo'
            ORDER BY c.id_categorias IS NULL, c.id_categorias, j.apellidos, j.nombres
        ";

        return $this->query($sql);
    }

    /**
     * Obtener jugadores con deuda
     * 
     * @return array - Jugadores que tienen deuda
     */
    public function obtenerConDeuda(): array
    {
        $sql = "
            SELECT * 
            FROM vista_jugadores
            WHERE pago IS NOT NULL
            ORDER BY apellidos, nombres
        ";
        
        return $this->query($sql);
    }

    /**
     * Crear un nuevo jugador
     *
     */
    public function crear(array $datos): int
    {
        $sql = "
            INSERT INTO jugadores (
                nombres,
                apellidos,
                fecha_nacimiento,
                id_responsable,
                id_categorias,
                id_eps,
                id_instructor,
                foto,
                iniciales,
                id_uniforme
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";

        $exito = $this->execute($sql, [
            $datos['nombres'],
            $datos['apellidos'],
            $datos['fecha_nacimiento'],
            $datos['id_responsable'] ?? null,
            $datos['id_categorias'],
            $datos['id_eps'],
            $datos['id_instructor'],
            $datos['foto'] ?? null,
            $datos['iniciales'] ?? null,
            $datos['id_uniforme'] ?? null,
        ]);

        // Si el INSERT no funcionó, no hay id que devolver
        if (!$exito) {
            return 0;
        }

        // lastInsertId() viene de la clase base Model (ver Model.php)
        return $this->lastInsertId();
    }

    public function obtenerParaEditar(int $id): ?array
    {
        $sql = "
            SELECT
                j.*,
                doc.documento,
                doc.id_tipo_documento,
                r.nombres AS responsable_nombres,
                r.apellidos AS responsable_apellidos,
                r.id_tipo_documento AS responsable_id_tipo_documento,
                r.identificacion AS responsable_identificacion,
                r.numero_celular AS responsable_numero_celular,
                u.numero_camisa,
                u.talla_camisa,
                u.talla_media
            FROM jugadores j
            LEFT JOIN uniformes_tallas u ON u.id_uniforme = j.id_uniforme
            LEFT JOIN documentos doc ON doc.id_jugadores = j.id_jugadores
            LEFT JOIN responsables r ON r.id_responsable = j.id_responsable
            WHERE j.id_jugadores = ?
            LIMIT 1
        ";

        return $this->queryOne($sql, [$id]);
    }



    /**
     * Actualizar un jugador
     */
    public function actualizar(int $id, array $datos): bool
    {
        // NOTA: se corrigió igual que crear() -> mismas columnas reales
        // de la tabla jugadores. Aún no está conectada a ninguna ruta,
        // pero la dejamos coherente con el resto del modelo.
        $sql = "
            UPDATE jugadores
            SET nombres = ?,
                apellidos = ?,
                fecha_nacimiento = ?,
                id_responsable = ?,
                id_categorias = ?,
                id_eps = ?,
                id_instructor = ?,
                iniciales = ?,
                foto = COALESCE(?, foto),
                id_uniforme = ?
            WHERE id_jugadores = ?
        ";

        return $this->execute($sql, [
            $datos['nombres'] ?? null,
            $datos['apellidos'] ?? null,
            $datos['fecha_nacimiento'] ?? null,
            $datos['id_responsable'] ?? null,
            $datos['id_categorias'] ?? null,
            $datos['id_eps'] ?? null,
            $datos['id_instructor'] ?? null,
            $datos['iniciales'] ?? null,
            $datos['foto'] ?? null,
            $datos['id_uniforme'] ?? null,
            $id
        ]);
    }

    /**
     * Contar jugadores
     */
    public function contar(): int
    {
        $sql = "SELECT COUNT(*) as total FROM vista_jugadores";
        $result = $this->queryOne($sql);
        return $result['total'] ?? 0;
    }
}