<?php
declare(strict_types=1);

namespace B2C\Models;

use B2C\Helpers\Database;
use PDO;

/**
 * Base B2C PDO Model with soft-delete and pagination support
 */
abstract class BaseModel
{
    protected PDO $db;
    protected string $table = '';
    protected string $primaryKey = 'id';
    protected bool $softDelete = true;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getInstance()->getConnection();
    }

    public function getDb(): PDO
    {
        return $this->db;
    }

    public function findById(int $id): ?array
    {
        $sql = "SELECT * FROM {$this->table} WHERE {$this->primaryKey} = :id";
        if ($this->softDelete) {
            $sql .= ' AND deleted_at IS NULL';
        }
        $sql .= ' LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function findOneBy(array $conditions): ?array
    {
        [$whereSql, $params] = $this->buildWhere($conditions);
        $sql = "SELECT * FROM {$this->table}{$whereSql} LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function findAll(
        array $conditions = [],
        string $orderBy = 'id DESC',
        int $limit = 100,
        int $offset = 0
    ): array {
        [$whereSql, $params] = $this->buildWhere($conditions);
        $safeOrder = $this->sanitizeOrderBy($orderBy);
        $sql = "SELECT * FROM {$this->table}{$whereSql} ORDER BY {$safeOrder} LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function create(array $data): int
    {
        $columns = array_keys($data);
        $placeholders = array_map(static fn(string $col): string => ':' . $col, $columns);

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->table,
            implode(', ', $columns),
            implode(', ', $placeholders)
        );

        $stmt = $this->db->prepare($sql);
        $params = [];
        foreach ($data as $col => $val) {
            $params[':' . $col] = $val;
        }
        $stmt->execute($params);

        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        if ($data === []) {
            return false;
        }

        $sets = [];
        $params = [':_pk_id' => $id];
        foreach ($data as $col => $val) {
            $sets[] = "{$col} = :{$col}";
            $params[':' . $col] = $val;
        }

        $sql = "UPDATE {$this->table} SET " . implode(', ', $sets) . " WHERE {$this->primaryKey} = :_pk_id";
        if ($this->softDelete) {
            $sql .= ' AND deleted_at IS NULL';
        }

        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    public function softDelete(int $id): bool
    {
        if (!$this->softDelete) {
            $stmt = $this->db->prepare("DELETE FROM {$this->table} WHERE {$this->primaryKey} = :id");
            return $stmt->execute([':id' => $id]);
        }

        $stmt = $this->db->prepare(
            "UPDATE {$this->table} SET deleted_at = NOW() WHERE {$this->primaryKey} = :id AND deleted_at IS NULL"
        );
        return $stmt->execute([':id' => $id]);
    }

    public function paginate(
        array $conditions = [],
        int $page = 1,
        int $perPage = 20,
        string $orderBy = 'id DESC'
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        [$whereSql, $params] = $this->buildWhere($conditions);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM {$this->table}{$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $items = $this->findAll($conditions, $orderBy, $perPage, $offset);

        return [
            'items' => $items,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    protected function buildWhere(array $conditions): array
    {
        $clauses = [];
        $params = [];

        if ($this->softDelete) {
            $clauses[] = 'deleted_at IS NULL';
        }

        $idx = 0;
        foreach ($conditions as $col => $val) {
            $param = ':w_' . $idx++;
            if ($val === null) {
                $clauses[] = "{$col} IS NULL";
            } else {
                $clauses[] = "{$col} = {$param}";
                $params[$param] = $val;
            }
        }

        $whereSql = $clauses !== [] ? ' WHERE ' . implode(' AND ', $clauses) : '';
        return [$whereSql, $params];
    }

    protected function sanitizeOrderBy(string $orderBy): string
    {
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(\s+(ASC|DESC))?$/i', trim($orderBy))) {
            return trim($orderBy);
        }
        return $this->primaryKey . ' DESC';
    }
}
