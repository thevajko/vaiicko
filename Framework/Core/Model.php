<?php

namespace Framework\Core;

use Exception;
use Framework\DB\Connection;
use Framework\DB\DefaultConventions;
use Framework\DB\IDbConvention;
use Framework\DB\ResultSet;
use Framework\Http\HttpException;
use Framework\Http\Request;
use PDO;
use PDOException;

/**
 * Class Model
 *
 * Abstract base class that serves as a foundation for all models within the application. This class provides basic
 * Create, Read, Update, and Delete (CRUD) operations and defines a standard structure for model interactions
 * with the database.
 *
 * Customization for subclasses:
 * - To set a custom table name: define `protected static ?string $tableName = 'my_table';`
 * - To set a custom primary key: define `protected static ?string $primaryKey = 'my_pk';`
 * - To map DB columns to properties: define `protected static array $columnsMap = ['db_column' => 'propertyName'];`
 * - To allow only some properties to be set by fill() (from a form): define `protected static ?array $fillable = ['title'];`
 * - To choose the properties in JSON (json_encode, $this->json()): define `protected static ?array $visible = ['id', 'title'];`
 *   (required unless Config::$modelRequireVisible is false; often it is better to build the array in the controller)
 *
 * @package App\Core\Storage
 */
abstract class Model implements \JsonSerializable
{
    /**
     * Names of properties (and SQL parameters) with sensitive values, matched anywhere in the name and in any letter
     * case: they are masked in the SQL debug output and left out of JSON if the list $visible is not required (unless
     * listed in $visible). It is only a safety net, the list cannot recognise every name (e.g. "email"), choose the data
     * for a client yourself.
     */
    public const SENSITIVE_NAME_PATTERN = '/password|passwd|pwd|heslo|token|secret|hash|api_?key|private_?key/i';

    /**
     * Optional overrides in subclasses.
     * - $tableName: custom DB table name
     * - $primaryKey: custom primary key column
     * - $columnsMap: map of DB column => property name
     * - $fillable: names of properties that can be set by fill() (null = all properties)
     * - $visible: names of the only properties put into JSON (null = an error, or all except the hidden ones if
     *   Config::$modelRequireVisible is false)
     * - $hidden: names of properties left out of JSON, in addition to the sensitive ones (SENSITIVE_NAME_PATTERN); used
     *   only if Config::$modelRequireVisible is false
     */
    protected static ?string $tableName = null;
    protected static ?string $primaryKey = null;
    protected static array $columnsMap = [];
    /** @var string[]|null */
    protected static ?array $fillable = null;
    /** @var string[]|null */
    protected static ?array $visible = null;
    /** @var string[]|null */
    protected static ?array $hidden = null;

    private static array $dbColumns = []; // Cache for database column names
    private static array $modelProperties = []; // Cache for model property names
    private static ?IDbConvention $dbConventions = null; // Instance for database naming conventions
    private static bool $requireFillable = true; // Whitelist required in fill(), see configure()
    private static bool $requireVisible = true; // Whitelist $visible required in jsonSerialize(), see configure()
    private mixed $_dbId = null; // Store the primary key value for the model
    private ?ResultSet $_resultSet = null; // ResultSet for related entity loading

    /**
     * Retrieves the table name associated with the model class.
     * Subclasses can override via `protected static ?string $tableName`.
     */
    protected static function getTableName(): string
    {
        if (!empty(static::$tableName)) {
            return static::$tableName;
        }
        return self::getConventions()->getTableName(get_called_class());
    }

    /**
     * Retrieves the default primary key column name for the model.
     * Subclasses can override via `protected static ?string $primaryKey`.
     */
    protected static function getPkColumnName(): string
    {
        if (!empty(static::$primaryKey)) {
            return static::$primaryKey;
        }
        return self::getConventions()->getPkColumnName(get_called_class());
    }

    /**
     * Retrieves the mapping of model property names to database column names.
     * Subclasses can override via `protected static array $columnsMap = ['db_col' => 'propertyName'];`.
     */
    protected static function getColumnsMap(): array
    {
        return static::$columnsMap ?? [];
    }

    /**
     * Sets the model's properties from an array of values, typically the data of a submitted form:
     * `$invalid = $post->fill($request->post(), ['title', 'price', 'published']);`
     *
     * To prevent mass assignment (e.g. a user adding `userId` or `role` field to the form), list the allowed properties
     * in `$fields` or in `static::$fillable`. The primary key and static properties are never set. If
     * `Config::$modelRequireFillable` is true, the list is required.
     *
     * The values are converted by the declared type of the property: an empty field sets null to a nullable number
     * (`?int`, `?float`), a number is accepted only as a whole valid number ("5", not "5abc"). Union types of these
     * (e.g. `int|float`) are supported too. A value that does not fit the type (or an array, e.g. title[]=x) is not
     * set, and the name of the property is returned, so the form can show an error at the field (e.g. by
     * `Validator::addInvalid()`). A property of a class type is never set, set it yourself. The values are not
     * validated otherwise (length, range...), use Validator for that.
     *
     * A checkbox that is not checked is not sent by the browser at all. Therefore an allowed `bool` property that is
     * missing in the data is set to false (otherwise a checked box could never be unchecked).
     *
     * The model does not know where the data come from (it does not depend on HTTP). Call it only in actions that
     * accept POST (#[AllowedMethods('POST')]), never with the data from the URL ($request->get()).
     *
     * @param array $data The values, e.g. $request->post().
     * @param string[]|null $fields Names of properties allowed to be set; null uses `static::$fillable` (null = all).
     * @return string[] Names of the properties not set because their value does not fit the type (empty if all fit).
     * @throws Exception If the list of allowed properties is required but neither `$fields` nor `static::$fillable`
     *                   is defined.
     */
    public function fill(array $data, ?array $fields = null): array
    {
        $allowed = $fields ?? static::$fillable;
        if ($allowed === null && self::$requireFillable) {
            throw new Exception(sprintf(
                'Model %s has no list of allowed properties for fill(). Define protected static ?array $fillable = '
                . '[...] in the model or pass the allowed fields: $model->fill($request->post(), [\'title\', ...]).',
                static::class
            ));
        }

        $properties = static::getModelProperties();
        $pkProperty = static::toPropertyName(static::getPkColumnName());

        // Unchecked checkboxes are not sent: an allowed bool property that is missing gets false
        foreach ($allowed ?? [] as $key) {
            if (!array_key_exists($key, $data) && isset($properties[$key]) && $key !== $pkProperty) {
                $type = (new \ReflectionProperty($this, $key))->getType();
                if ($type instanceof \ReflectionNamedType && $type->getName() === 'bool') {
                    $this->{$key} = false;
                }
            }
        }

        $invalid = [];
        foreach ($data as $key => $value) {
            if ($allowed !== null && !in_array($key, $allowed, true)) {
                continue;
            }
            // Only declared non-static properties, never the primary key (record identity is kept in the model)
            if (!array_key_exists($key, $properties) || $key === $pkProperty) {
                continue;
            }
            if (!self::convertToPropertyType(new \ReflectionProperty($this, $key), $value, $converted)) {
                $invalid[] = $key;
                continue;
            }
            $this->{$key} = $converted;
        }
        return $invalid;
    }

    /**
     * Populates the model's properties with the data of a form sent by POST.
     *
     * @deprecated Since 4.0, use `$model->fill($request->post(), [...])` in an action with #[AllowedMethods('POST')].
     *             The model should not depend on the HTTP request. Kept for the applications from version 3.
     *
     * @param Request $request The incoming HTTP request.
     * @param string[]|null $fields Names of properties allowed to be set; null uses `static::$fillable`.
     * @return string[] Names of the properties not set because their value does not fit the type.
     * @throws Exception If the list of allowed properties is required but not defined.
     * @throws HttpException 405 if the request is not POST.
     */
    public function setFromRequest(Request $request, ?array $fields = null): array
    {
        if (!$request->isPost()) {
            throw new HttpException(405, 'setFromRequest() reads only the data of a form sent by the POST method.');
        }
        return $this->fill($request->post(), $fields);
    }

    /**
     * Converts a value from the request (a string) to the declared type of the property.
     *
     * Whether the value fits is returned separately from the value, so no value (e.g. a text equal to some marker) can
     * be mistaken for an invalid one. Supported types: string, int, float, bool, mixed, no type, nullable types and
     * union types of them (e.g. int|float). A text is kept as it is if the type allows string; otherwise it is
     * converted to the first fitting type in the order int, float, bool (the order PHP uses). A class or intersection
     * type never fits, set such a property yourself.
     *
     * @param \ReflectionProperty $property The property.
     * @param mixed $value The value from the request.
     * @param mixed $converted The converted value (null if the value does not fit).
     * @return bool Whether the value fits the type of the property.
     */
    private static function convertToPropertyType(\ReflectionProperty $property, mixed $value, mixed &$converted): bool
    {
        $converted = null;
        // DB columns are scalar, an array (e.g. title[]=x) never fits
        if (!is_string($value)) {
            return false;
        }
        $type = $property->getType();
        if ($type === null) {
            $converted = $value;    // no type: the value is set as it is
            return true;
        }
        if ($type instanceof \ReflectionNamedType) {
            $names = [$type->getName()];
        } elseif ($type instanceof \ReflectionUnionType) {
            // members of a DNF type like (A&B)|null are intersection types, they never fit
            $names = array_map(fn($t) => $t instanceof \ReflectionNamedType ? $t->getName() : '', $type->getTypes());
        } else {
            return false;           // an intersection type (A&B) is always an object
        }

        if (array_intersect($names, ['string', 'mixed']) !== []) {
            $converted = $value;    // a text fits as it is, also in int|string (PHP keeps it a string too)
            return true;
        }
        if ($value === '' && $type->allowsNull()) {
            return true;            // an empty field of a nullable number or bool: null
        }
        foreach (['int', 'float', 'bool'] as $name) {
            if (!in_array($name, $names, true)) {
                continue;
            }
            $converted = match ($name) {
                'int' => filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
                'float' => filter_var(str_replace(',', '.', $value), FILTER_VALIDATE_FLOAT, FILTER_NULL_ON_FAILURE),
                'bool' => filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE),
            };
            if ($converted !== null) {
                return true;
            }
        }
        return false;               // e.g. "abc" for int, or a class type
    }

    /**
     * Retrieves all models from the database.
     *
     * This method accepts optional parameters for filtering, ordering, limiting, and offsetting results.
     *
     * @param string|null $whereClause Optional WHERE clause for filtering results.
     * @param array $whereParams Optional parameters for the WHERE clause.
     * @param string|null $orderBy Optional sorting: column names of the table, each optionally followed by ASC or DESC,
     *                             separated by commas (e.g. "`createdAt` DESC, `id`"), or RAND() for a random order. Other
     *                             SQL is not allowed, so a value from the user cannot cause SQL injection.
     * @param int|null $limit Optional limit on the number of results.
     * @param int|null $offset Optional offset for paginating results.
     * @return static[] An array of model instances retrieved from the database.
     * @throws Exception If there is an error executing the SQL query or $orderBy is not valid.
     */
    public static function getAll(
        ?string $whereClause = null,
        array   $whereParams = [],
        ?string $orderBy = null,
        ?int    $limit = null,
        ?int    $offset = null
    ): array
    {
        try {
            $sql = "SELECT " . static::getDBColumnNamesList() . " FROM `" . static::getTableName() . "`";
            if ($whereClause != null) {
                $sql .= " WHERE $whereClause";
            }
            if ($orderBy !== null) {
                $sql .= " ORDER BY " . static::buildOrderBy($orderBy);
            }
            if ($limit !== null) {
                $sql .= " LIMIT $limit";
            }
            if ($offset !== null) {
                $sql .= " OFFSET $offset";
            }

            $stmt = Connection::getInstance()->prepare($sql);
            $stmt->execute($whereParams);
            $models = $stmt->fetchAll(PDO::FETCH_CLASS | PDO::FETCH_PROPS_LATE, static::class);
            $dataSet = new ResultSet($models);
            /** @var static $model */
            foreach ($models as $model) {
                $model->_dbId = $model->getIdValue();
                $model->_resultSet = $dataSet;
            }
            return $models;
        } catch (PDOException $exception) {
            throw new Exception('Query failed: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Retrieves a single model instance from the database by its primary key.
     *
     * @param mixed $id The primary key value of the desired model.
     * @return static|null The model instance, or null if not found.
     * @throws Exception If there is an error executing the SQL query.
     */
    public static function getOne(mixed $id): ?static
    {
        if ($id === null) {
            return null;
        }

        try {
            $sql = "SELECT " . static::getDBColumnNamesList() . " FROM `" . static::getTableName() . "` WHERE `" .
                static::getPkColumnName() . "`=?";
            $stmt = Connection::getInstance()->prepare($sql);
            $stmt->setFetchMode(PDO::FETCH_CLASS | PDO::FETCH_PROPS_LATE, static::class);
            $stmt->execute([$id]);
            $model = $stmt->fetch() ?: null;
            if ($model !== null) {
                $model->_dbId = $model->getIdValue();
                $model->_resultSet = new ResultSet([$model]);
            }
            return $model;
        } catch (PDOException $exception) {
            throw new Exception('Query failed: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Retrieves a single model by its primary key, or ends with the error 404 if it does not exist.
     *
     * Typical use in an action: `$post = Post::getOneOrFail($request->getInt('id', min: 1));` The model throws
     * ModelNotFoundException (it does not know anything about HTTP), which the framework turns into the error 404.
     *
     * @param mixed $id The primary key value (null, e.g. a missing URL parameter, is also "not found").
     * @return static The model instance.
     * @throws ModelNotFoundException If the record does not exist.
     * @throws Exception If there is an error executing the SQL query.
     */
    public static function getOneOrFail(mixed $id): static
    {
        return static::getOne($id) ?? throw new ModelNotFoundException(
            static::class . ' with ID ' . var_export($id, true) . ' was not found in the table `'
            . static::getTableName() . '`.'
        );
    }

    /**
     * Counts the number of models in the database.
     *
     * @param string|null $whereClause Optional WHERE clause for filtering results.
     * @param array $whereParams Optional parameters for the WHERE clause.
     * @return int The count of models matching the criteria.
     * @throws Exception If there is an error executing the SQL query.
     */
    public static function getCount(?string $whereClause = null, array $whereParams = []): int
    {
        try {
            $sql = "SELECT COUNT(*) FROM `" . static::getTableName() . "`";
            if ($whereClause !== null) {
                $sql .= " WHERE $whereClause";
            }

            $stmt = Connection::getInstance()->prepare($sql);
            $stmt->execute($whereParams);
            return (int)$stmt->fetchColumn();
        } catch (PDOException $exception) {
            throw new Exception('Query failed: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Saves the current model instance to the database.
     *
     * If the model was loaded from the database (or already saved), it updates the existing record; otherwise, it
     * inserts a new record. When inserting, columns whose properties are null are left out of the INSERT statement,
     * so the database can use their DEFAULT values. The values set by the database are then loaded back to the
     * model properties.
     *
     * @return void
     * @throws Exception If there is an error executing the SQL query.
     */
    public function save(): void
    {
        // Checks the properties first (e.g. a private one), so nothing is written to the database if the model is wrong
        static::getModelProperties();
        try {
            $data = array_fill_keys(static::getDbColumns(), null);
            foreach ($data as $key => &$item) {
                $prop = static::toPropertyName($key);
                $item = isset($this->{$prop}) ? $this->{$prop} : null;
            }
            // Insert new record
            if ($this->_dbId === null) {
                // Null values are not inserted, so the DB can use the DEFAULT values of the columns
                $omittedColumns = array_keys(array_filter($data, fn($value) => $value === null));
                $data = array_filter($data, fn($value) => $value !== null);
                $arrColumns = array_map(fn($item) => (':' . $item), array_keys($data));
                $columns = empty($data) ? '' : '`' . implode('`,`', array_keys($data)) . "`";
                $params = implode(',', $arrColumns);
                $sql = "INSERT INTO `" . static::getTableName() . "` ($columns) VALUES ($params)";
                $stmt = Connection::getInstance()->prepare($sql);
                $stmt->execute($data);

                // The primary key is generated by the DB (AUTO_INCREMENT), if it was not set in the model
                $pkPropertyName = static::toPropertyName(static::getPkColumnName());
                if (!isset($this->{$pkPropertyName})) {
                    $this->{$pkPropertyName} = Connection::getInstance()->lastInsertId();
                }
                // From now on, the model represents the inserted record, so the next save() will update it
                $this->_dbId = $this->{$pkPropertyName};

                // Load the values set by the DB (DEFAULT), otherwise the next save() would overwrite them with null
                $omittedColumns = array_diff($omittedColumns, [static::getPkColumnName()]);
                if (!empty($omittedColumns)) {
                    $sql = "SELECT `" . implode('`,`', $omittedColumns) . "` FROM `" . static::getTableName() .
                        "` WHERE `" . static::getPkColumnName() . "`=?";
                    $stmt = Connection::getInstance()->prepare($sql);
                    $stmt->execute([$this->_dbId]);
                    foreach ($stmt->fetch(PDO::FETCH_ASSOC) ?: [] as $column => $value) {
                        $this->{static::toPropertyName($column)} = $value;
                    }
                }
                // Update existing record
            } else {
                $arrColumns = array_map(fn($item) => ("`" . $item . '`=:' . $item), array_keys($data));
                $columns = implode(',', $arrColumns);
                $sql = "UPDATE `" . static::getTableName() . "` SET $columns WHERE `" . static::getPkColumnName() .
                    "`=:__pk";
                $stmt = Connection::getInstance()->prepare($sql);
                $data["__pk"] = $this->_dbId;
                $stmt->execute($data);
            }
        } catch (PDOException $exception) {
            throw new Exception('Query failed: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Deletes the current model instance from the database.
     *
     * If the model has no primary key value (it was never saved), nothing happens. If the record no longer exists in
     * the database, an exception is thrown. After deleting, the model no longer represents a record in the database,
     * so a subsequent save() would insert it as a new record.
     *
     * @throws ModelNotFoundException If the record does not exist in the database (any more).
     * @throws Exception If there is an error executing the SQL query.
     */
    public function delete(): void
    {
        if ($this->getIdValue() === null) {
            return;
        }
        try {
            $sql = "DELETE FROM `" . static::getTableName() . "` WHERE `" . static::getPkColumnName() . "`=?";
            $stmt = Connection::getInstance()->prepare($sql);
            $stmt->execute([$this->getIdValue()]);
            if ($stmt->rowCount() == 0) {
                // Somebody else has deleted it meanwhile; without being caught it ends with the error 404
                throw new ModelNotFoundException(static::class . ' with ID ' . var_export($this->getIdValue(), true)
                    . ' was not found in the table `' . static::getTableName() . '`.');
            }
            $this->_dbId = null;
        } catch (PDOException $exception) {
            throw new Exception('Query failed: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Executes a raw SQL query and returns the result.
     *
     * This method is designed to run custom SQL queries that may not fit the standard CRUD operations provided
     * by the model. It prepares and executes the query securely using parameter binding to prevent SQL injection.
     *
     * @param string $sql The raw SQL query to be executed.
     * @param array $bindParams An associative array of parameters to bind to the SQL query.
     *                          Keys should match the named placeholders in the SQL statement.
     * @return array The result set as an array of associative arrays, with each associative array
     *               representing a row from the result. If no rows are returned, an empty array is returned.
     * @throws Exception If there is an error executing the SQL query, an Exception is thrown with
     *                   the PDOException's message for easier debugging.
     */
    public static function executeRawSQL(string $sql, array $bindParams = []): array
    {
        try {
            $stmt = Connection::getInstance()->prepare($sql);
            $stmt->execute($bindParams);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $exception) {
            throw new Exception('Query failed: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Loads referenced entity of type $modelClass using default property.
     * @param class-string<Model> $modelClass Model to load (must extend Model)
     * @param string|null $refColumn Change DB column name used to load referenced property
     * @return mixed
     * @throws Exception
     */
    public function getOneRelated(string $modelClass, ?string $refColumn = null): mixed
    {
        if ($modelClass !== static::class && !is_subclass_of($modelClass, self::class)) {
            throw new Exception("Parameter modelClass must be a subclass of " . self::class);
        }
        $refColumn ??= static::getConventions()->getFkColumn($modelClass);

        // Ensure this entity was loaded from DB (has a ResultSet) before attempting to resolve relations
        if ($this->_resultSet === null) {
            throw new Exception('Related retrieval requires the entity to be hydrated from the database. Obtain the entity via Model::getOne()/Model::getAll() or otherwise load it from the DB before resolving relations.');
        }

        $ownerProp = self::toPropertyName($refColumn);
        $ownerVal = isset($this->{$ownerProp}) ? $this->{$ownerProp} : null;
        return $this->_resultSet->getOneRelated(
            $modelClass,
            self::toPropertyName($refColumn),
            fn($e) => (isset($e->{self::toPropertyName($refColumn)}) ? $e->{self::toPropertyName($refColumn)} : null),
            fn($e) => $e->getIdValue(),
            $modelClass::getPkColumnName(),
            $ownerVal,
        );
    }

    /**
     * Loads entity of type $modelClass which reference this entity.
     * @param class-string<Model> $modelClass Model to load (must extend Model)
     * @param string|null $refColumn Db column name used to reference this entity
     * @param string|null $where Additional conditions to restrict loaded references
     * @param array $whereParams
     * @return array
     * @throws Exception
     */
    public function getAllRelated(string $modelClass, ?string $refColumn = null, ?string $where = null, array $whereParams = []
    ): array
    {
        if ($modelClass !== static::class && !is_subclass_of($modelClass, self::class)) {
            throw new Exception("Parameter modelClass must be a subclass of " . self::class);
        }

        $refColumn ??= self::getConventions()->getFkColumn(static::class);

        // Ensure this entity was loaded from DB (has a ResultSet) before attempting to resolve relations
        if ($this->_resultSet === null) {
            throw new Exception('Related retrieval requires the entity to be hydrated from the database. Obtain the entity via Model::getOne()/Model::getAll() or otherwise load it from the DB before resolving relations.');
        }

        return $this->_resultSet->getAllRelated(
            $modelClass,
            $refColumn,
            $where,
            $whereParams,
            fn($e) => $e->getIdValue(),
            fn($e) => (isset($e->{self::toPropertyName($refColumn)}) ? $e->{self::toPropertyName($refColumn)} : null),
            $this->getIdValue()
        );
    }

    /**
     * Default implementation of the JSON serialize method. Converts the model's properties to an array for JSON
     * serialization (e.g. `$this->json($post)` in a controller).
     *
     * Only the properties listed in `static::$visible` are put into JSON (an allowlist: a property added later, e.g.
     * an e-mail, does not get into the API by mistake). A model without the list cannot be converted to JSON, unless
     * Config::$modelRequireVisible is false: then all properties are put into JSON except the hidden ones, i.e.
     * the properties with a sensitive name (SENSITIVE_NAME_PATTERN: "password", "token", "secret", "heslo", "hash"...)
     * and the properties listed in `static::$hidden`. Such a denylist cannot recognise e.g. an e-mail.
     *
     * In an API it is usually better to build the array for the client explicitly (see the documentation).
     *
     * @return array An associative array of the model's properties for JSON output.
     * @throws \LogicException If the list $visible is required but the model does not define it.
     */
    public function jsonSerialize(): array
    {
        $properties = get_object_vars($this);
        unset($properties["_dbId"]); // Remove internal object ID
        unset($properties["_resultSet"]); //Remove resultset
        if (static::$visible !== null) {
            return array_intersect_key($properties, array_flip(static::$visible));
        }
        if (self::$requireVisible) {
            throw new \LogicException(sprintf(
                'Model %s has no list of properties for JSON. Build the array for the client in the controller, e.g. '
                . '$this->json([\'id\' => $post->getId(), ...]), or define protected static ?array $visible = '
                . '[\'id\', ...] in the model.',
                static::class
            ));
        }
        foreach (array_keys($properties) as $name) {
            if (preg_match(self::SENSITIVE_NAME_PATTERN, $name) === 1 || in_array($name, static::$hidden ?? [], true)) {
                unset($properties[$name]);
            }
        }
        return $properties;
    }

    /**
     * Validates the ORDER BY clause and returns it with quoted column names.
     *
     * Only columns of the table (optionally followed by ASC or DESC) and RAND() are allowed. The ORDER BY clause cannot
     * be passed as a parameter (?) of a prepared statement, so without this check a value from the user (e.g. a sort
     * column from the URL) could inject any SQL.
     *
     * @param string $orderBy The ORDER BY clause, e.g. "`createdAt` DESC, `id`".
     * @return string The validated clause, e.g. "`createdAt` DESC, `id` ASC".
     * @throws Exception If the clause contains anything other than columns of the table, ASC/DESC and RAND().
     */
    private static function buildOrderBy(string $orderBy): string
    {
        $columns = static::getDbColumns();
        $parts = [];
        foreach (explode(',', $orderBy) as $part) {
            $part = trim($part);
            if (strcasecmp($part, 'RAND()') === 0) {
                $parts[] = 'RAND()';
                continue;
            }
            if (!preg_match('/^`?([A-Za-z_][A-Za-z0-9_]*)`?(?:\s+(ASC|DESC))?$/i', $part, $matches)
                || !in_array($matches[1], $columns, true)
            ) {
                throw new Exception(sprintf(
                    'Invalid orderBy "%s" for table `%s`. Use column names of the table, each optionally followed by ' .
                    'ASC or DESC, separated by commas (e.g. "`id` DESC"), or RAND(). Columns: %s. If the sort order ' .
                    'comes from the user, map it to an allowed value: $allowed = [\'newest\' => \'`id` DESC\', ...].',
                    $orderBy,
                    static::getTableName(),
                    implode(', ', $columns)
                ));
            }
            $parts[] = '`' . $matches[1] . '` ' . strtoupper($matches[2] ?? 'ASC');
        }
        return implode(', ', $parts);
    }

    /**
     * Retrieves an array of column names from the associated database table. Caches the results to optimize performance
     * on subsequent calls.
     *
     * @return array An array of column names from the model's database table.
     * @throws Exception If the query fails due to a database error.
     */
    private static function getDbColumns(): array
    {
        if (isset(self::$dbColumns[static::class])) {
            return self::$dbColumns[static::class];
        }
        try {
            $sql = "DESCRIBE `" . static::getTableName() . "`";
            $stmt = Connection::getInstance()->prepare($sql);
            $stmt->execute([]);
            self::$dbColumns[static::class] = array_column($stmt->fetchAll(), 'Field');
            return self::$dbColumns[static::class];
        } catch (PDOException $exception) {
            if ($exception->getCode() === '42S02') {
                // The most common cause: the name of the table derived from the name of the class (English plural)
                throw new Exception(sprintf(
                    'The table `%s` for the model %s does not exist. The name of the table is derived from the name of '
                    . 'the class as an English plural (e.g. Post -> posts, Category -> categories, but Clanok -> '
                    . 'clanoks). Create the table, or set its name in the model: protected static ?string $tableName '
                    . '= \'%s\';',
                    static::getTableName(),
                    static::class,
                    static::getTableName()
                ), 0, $exception);
            }
            throw new Exception('Query failed: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Retrieves the value of the model's primary key. This is used internally to identify the model instance
     * in the database.
     *
     * @return mixed The value of the primary key property for the model.
     */
    private function getIdValue(): mixed
    {
        $pk = static::getPkColumnName();
        $prop = static::toPropertyName($pk);
        return isset($this->{$prop}) ? $this->{$prop} : null;
    }

    /**
     * Retrieves an array of property names from the model class.
     * Uses reflection to get all declared properties (excluding private framework properties).
     *
     * @return array An associative array of property names as keys with boolean true as values.
     */
    private static function getModelProperties(): array
    {
        if (isset(self::$modelProperties[static::class])) {
            return self::$modelProperties[static::class];
        }
        
        $reflection = new \ReflectionClass(static::class);
        $properties = [];
        foreach ($reflection->getProperties() as $property) {
            $propertyName = $property->getName();
            // Exclude static properties
            if ($property->isStatic()) {
                continue;
            }
            // Exclude private properties that start with underscore (internal framework properties)
            if ($property->isPrivate() && str_starts_with($propertyName, '_')) {
                continue;
            }
            // The class Model cannot read or write private properties of its subclass, so the record would not be
            // saved correctly (e.g. a private primary key would make save() insert a new record every time)
            if ($property->isPrivate()) {
                throw new Exception(sprintf(
                    'The property $%s of the model %s is private. Properties of a model must be protected (or public), '
                    . 'otherwise the framework cannot load and save them.',
                    $propertyName,
                    static::class
                ));
            }
            $properties[$propertyName] = true;
        }
        
        self::$modelProperties[static::class] = $properties;
        return $properties;
    }

    /**
     * Generates a list of database column names formatted for a SELECT SQL clause. Maps the database column names
     * to their corresponding model property names. Only includes columns that have corresponding properties in the model.
     *
     * @return string A comma-separated string of formatted column names for SQL SELECT.
     * @throws Exception If the query fails due to a database error or if there are extra columns in the database.
     */
    private static function getDBColumnNamesList(): string
    {
        $dbColumns = [];
        $modelProperties = static::getModelProperties();
        $extraColumns = [];
        
        foreach (static::getDbColumns() as $columnName) {
            $propertyName = static::toPropertyName($columnName);
            
            // Check if the property exists in the model
            if (!isset($modelProperties[$propertyName])) {
                $extraColumns[] = $columnName;
                continue;
            }
            
            // Names are always quoted, so columns named like SQL keywords (e.g. `order`, `key`) work too
            if ($propertyName != $columnName) {
                $dbColumns[] = "`$columnName` AS `$propertyName`";
            } else {
                $dbColumns[] = "`$columnName`";
            }
        }
        
        // Throw a descriptive error if there are extra columns in the database
        if (!empty($extraColumns)) {
            $columnList = implode(', ', array_map(fn($col) => "`$col`", $extraColumns));
            throw new Exception(sprintf(
                'Database table `%s` contains columns that do not have corresponding properties in model class `%s`: %s. ' .
                'Please add these properties to the model class or remove them from the database table.',
                static::getTableName(),
                static::class,
                $columnList
            ));
        }
        
        return implode(', ', $dbColumns);
    }

    /**
     * Converts a database column name to the corresponding model property name.
     * Uses `$columnsMap` when provided in the subclass; otherwise falls back to conventions.
     */
    private static function toPropertyName(string $columnName): string
    {
        $customMapping = static::getColumnsMap();
        if (isset($customMapping[$columnName])) {
            return $customMapping[$columnName];
        } else {
            return static::getConventions()->toPropertyName($columnName);
        }
    }

    /**
     * Configures all models. It is called by the App constructor with the values from Config, so it is not needed to
     * call it in the application.
     *
     * @param IDbConvention $conventions The naming conventions used in the database (Config::$dbConventionsClass).
     * @param bool $requireFillable Require a whitelist in fill() (Config::$modelRequireFillable).
     * @param bool $requireVisible Require the whitelist $visible for JSON (Config::$modelRequireVisible).
     * @return void
     */
    public static function configure(IDbConvention $conventions, bool $requireFillable, bool $requireVisible = true): void
    {
        self::$dbConventions = $conventions;
        self::$requireFillable = $requireFillable;
        self::$requireVisible = $requireVisible;
    }

    /**
     * Retrieves the instance of the naming conventions used in the database (DefaultConventions, unless another one
     * was set by configure()).
     *
     * @return IDbConvention An instance of the naming conventions used for the database.
     */
    private static function getConventions(): IDbConvention
    {
        return self::$dbConventions ??= new DefaultConventions();
    }
}
