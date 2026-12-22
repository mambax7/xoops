<?php

declare(strict_types=1);

// Isolated handler doubles: this probe must never bootstrap the installed site.
define('XOOPS_ROOT_PATH', dirname(__DIR__, 2) . '/htdocs');
define('XOOPS_GROUP_ADMIN', 1);
define('XOOPS_GROUP_USERS', 2);
define('XOBJ_DTYPE_TXTBOX', 1);

class XoopsModule
{
    public array $values = ['mid' => 7];
    public array $errors = [];
    public function getVar(string $key): mixed { return $this->values[$key] ?? null; }
    public function setVar(string $key, mixed $value): void { $this->values[$key] = $value; }
    public function setErrors(string $error): void { $this->errors[] = $error; }
    public function getErrors(): array { return $this->errors; }
}

class Criteria
{
    public function __construct(string $key, mixed $value) {}
}

class XoopsMySQLDatabase
{
    public int $weightShift = 0;
    public function prefix(string $table): string { return $table; }
    public function quote(string $value): string { return "'" . $value . "'"; }
    public function exec(string $sql): bool
    {
        if ($GLOBALS['scenario'] === 'weight-failure') { return false; }
        $this->weightShift += str_contains($sql, 'field_weight + 1') ? 1 : -1;
        return true;
    }
    public function query(string $sql): mysqli_result
    {
        return (new ReflectionClass(mysqli_result::class))->newInstanceWithoutConstructor();
    }
    public function isResultSet(mixed $result): bool { return $result instanceof mysqli_result; }
    // Label migration is tested elsewhere; no stored labels in this probe.
    public function fetchRow(mysqli_result $result): array { return [0]; }
}

class XoopsDatabaseFactory
{
    public static function getDatabaseConnection(): XoopsMySQLDatabase { return $GLOBALS['xoopsDB']; }
}

function xoops_getHandler(string $name): object
{
    return $GLOBALS['handlers'][$name];
}

function xoops_getModuleHandler(string $name, string $dirname): object
{
    return $GLOBALS['handlers'][$name];
}

require XOOPS_ROOT_PATH . '/modules/system/include/update.php';

$results = [];
foreach (['absent', 'success', 'insert-failure', 'permission-failure', 'weight-failure', 'exception'] as $scenario) {
    $GLOBALS['scenario'] = $scenario;
    $GLOBALS['xoopsDB'] = new XoopsMySQLDatabase();
    $profile = new XoopsModule();
    $system = new XoopsModule();
    $fields = new class {
        public array $fields = [];
        public function getObjects(Criteria $criteria): array { return $this->fields; }
        public function create(): XoopsModule { return new XoopsModule(); }
        public function insert(XoopsModule $field, bool $force): bool
        {
            if ($GLOBALS['scenario'] === 'insert-failure') { return false; }
            if ($GLOBALS['scenario'] === 'exception') { throw new RuntimeException('test failure'); }
            $field->setVar('field_id', 42);
            $this->fields[] = $field;
            return true;
        }
    };
    $permissions = new class {
        public array $groups = [];
        public function getGroupIds(string $name, int $id, int $mid): array { return $this->groups; }
        public function addRight(string $name, int $id, int $group, int $mid): bool
        {
            if ($GLOBALS['scenario'] === 'permission-failure') { return false; }
            if ($name !== 'profile_edit' || $id !== 42 || $mid !== 7) {
                throw new RuntimeException('Incorrect permission target');
            }
            $this->groups[] = $group;
            return true;
        }
    };
    $GLOBALS['handlers'] = [
        'module' => new class($profile) {
            public function __construct(private XoopsModule $profile) {}
            public function getByDirname(string $dirname): XoopsModule|false
            {
                if ($dirname !== 'profile') { throw new RuntimeException('Incorrect module'); }
                return $GLOBALS['scenario'] === 'absent' ? false : $this->profile;
            }
        },
        'field' => $fields,
        'category' => new class {
            public function getObjects(Criteria $criteria): array { return []; }
        },
        'groupperm' => $permissions,
    ];
    $ok = system_languages_update_profile($system);
    if ($scenario === 'success') {
        $ok = $ok && system_languages_update_profile($system);
    }
    $results[$scenario] = [
        'ok' => $ok,
        'errors' => $system->getErrors(),
        'fields' => array_map(static fn (XoopsModule $field): array => $field->values, $fields->fields),
        'groups' => $permissions->groups,
        'weightShift' => $GLOBALS['xoopsDB']->weightShift,
    ];
    if (in_array($scenario, ['insert-failure', 'exception'], true)) {
        $failedScenario = $scenario;
        $GLOBALS['scenario'] = 'success';
        $profile->errors = []; // A retry is a fresh request; persisted fields/weights remain.
        $results[$failedScenario]['retryOk'] = system_languages_update_profile(new XoopsModule());
        $results[$failedScenario]['retryWeightShift'] = $GLOBALS['xoopsDB']->weightShift;
    }
}
echo json_encode($results, JSON_THROW_ON_ERROR);
