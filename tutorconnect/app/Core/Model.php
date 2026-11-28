<?php
/**
 * Base Model providing shared access to the PDO database connection.
 */

namespace App\Core;

use PDO;

abstract class Model
{
    protected PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Get the underlying PDO connection instance.
     */
    protected function db(): PDO
    {
        return $this->db;
    }
}
