<?php
class ApiKeyManager {
    private $connection;
    private $db_type;
    private $sqhost;
    private $squser;
    private $sqpass;
    private $sqdb;
    private $masterConnection;

    public function __construct() {
        global $connection, $db_type, $sqhost, $squser, $sqpass, $sqdb;
        $this->connection = $connection;
        $this->db_type = $db_type;
        $this->sqhost = $sqhost;
        $this->squser = $squser;
        $this->sqpass = $sqpass;
        $this->sqdb = $sqdb;
        
        // Connect to master database for API key validation
        $this->masterConnection = db_connect($this->sqhost, $this->squser, $this->sqpass, 'develop');
    }

    public function validateApiKey($apiKey) {
        if (empty($apiKey)) {
            error_log("Empty API key provided");
            return false;
        }

        // First check if the table exists in master database
        $tableCheck = "SELECT EXISTS (
            SELECT FROM information_schema.tables 
            WHERE table_schema = 'public' 
            AND table_name = 'api_keys'
        )";
        
        // Use master connection for API key validation
        $tableResult = pg_query($this->masterConnection, $tableCheck);
        $tableExists = pg_fetch_result($tableResult, 0, 0) === 't';

        if (!$tableExists) {
            error_log("API Keys table does not exist in master database");
            return false;
        }

        $query = "SELECT * FROM api_keys WHERE api_key = '" . pg_escape_string($apiKey) . "' AND active = true";
        
        // Use master connection for API key validation
        $result = pg_query($this->masterConnection, $query);
        
        if ($row = pg_fetch_assoc($result)) {
            return $row;
        }
        return false;
    }

    public function connectToUserDatabase($database) {
        if ($this->db_type == 'mysql' || $this->db_type == 'mysqli') {
            if (!mysqli_select_db($this->connection, $database)) {
                error_log("Failed to select MySQL database: " . mysqli_error($this->connection));
                return false;
            }
        } else {
            $this->connection = db_connect($this->sqhost, $this->squser, $this->sqpass, $database);
            if (!$this->connection) {
                error_log("Failed to connect to PostgreSQL database");
                return false;
            }
        }
        return true;
    }

    public function getDatabaseConnection() {
        return $this->connection;
    }
} 