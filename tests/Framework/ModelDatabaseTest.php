<?php

namespace Tests\Framework;

use Framework\Core\Model;
use Framework\Core\ModelNotFoundException;
use Framework\DB\Connection;
use Framework\Http\HttpException;
use PHPUnit\Framework\TestCase;

class DbItem extends Model
{
    protected static ?string $tableName = 'test_items';
    protected static ?array $fillable = ['title'];
    protected static ?array $visible = ['id', 'order', 'title', 'createdAt'];

    public ?int $id = null;
    public ?int $order = null;          // a column named like an SQL keyword
    public ?string $title = null;
    public ?string $password = null;
    public ?string $createdAt = null;   // set by the database (DEFAULT)
}

/**
 * Tests of Model with a real database (MariaDB/MySQL from .env or the environment variables). The test uses only
 * a temporary table, which disappears when the connection is closed. Without a database, the tests are skipped.
 */
class ModelDatabaseTest extends TestCase
{
    protected function setUp(): void
    {
        try {
            $db = Connection::getInstance();
        } catch (\Throwable $e) {
            // In CI (TESTS_REQUIRE_DB=1) a missing database is an error, the tests must not be silently skipped
            if (getenv('TESTS_REQUIRE_DB')) {
                $this->fail('Database is not available: ' . $e->getMessage());
            }
            $this->markTestSkipped('Database is not available: ' . $e->getMessage());
        }
        $db->exec('DROP TEMPORARY TABLE IF EXISTS `test_items`');
        $db->exec('CREATE TEMPORARY TABLE `test_items` (`id` INT AUTO_INCREMENT PRIMARY KEY, `order` INT NULL, '
            . '`title` VARCHAR(100) NULL, `password` VARCHAR(100) NULL, `createdAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        foreach ([[2, 'b'], [1, 'a'], [3, 'c']] as [$order, $title]) {
            $item = new DbItem();
            $item->order = $order;
            $item->title = $title;
            $item->password = 'hash';
            $item->save();
        }
    }

    private static function titles(array $items): string
    {
        return implode(',', array_map(fn(DbItem $item) => $item->title, $items));
    }

    public function testSaveAndLoadWithKeywordColumn(): void
    {
        $this->assertCount(3, DbItem::getAll());
        $item = DbItem::getOne(1);
        $this->assertSame('b', $item->title);
        $this->assertSame(2, $item->order);
        $this->assertNotNull($item->createdAt, 'DEFAULT value is loaded back after INSERT');
    }

    public function testUpdateAndDelete(): void
    {
        $item = DbItem::getOne(2);
        $item->title = 'changed';
        $item->save();
        $this->assertSame('changed', DbItem::getOne(2)->title);
        $this->assertSame(3, DbItem::getCount());

        $item->delete();
        $this->assertNull(DbItem::getOne(2));
        $this->assertSame(2, DbItem::getCount());
    }

    public function testWhereWithParameters(): void
    {
        $this->assertSame('a', self::titles(DbItem::getAll('`title` = ?', ['a'])));
        $this->assertSame([], DbItem::getAll('`title` = ?', ["' OR '1'='1"]));
    }

    public function testValidOrderBy(): void
    {
        $this->assertSame('c,b,a', self::titles(DbItem::getAll(orderBy: '`order` DESC')));
        $this->assertSame('a,b,c', self::titles(DbItem::getAll(orderBy: 'order asc, id desc')));
        $this->assertCount(3, DbItem::getAll(orderBy: 'RAND()'));
        $this->assertSame('b', self::titles(DbItem::getAll(orderBy: '`id`', limit: 1)));
    }

    public function testInvalidOrderByIsRejected(): void
    {
        foreach (['IF((SELECT 1)=1, id, title)', 'id; DROP TABLE test_items', 'nope DESC', 'id DESC LIMIT 1', '`id` DESCX'] as $orderBy) {
            try {
                DbItem::getAll(orderBy: $orderBy);
                $this->fail("orderBy \"$orderBy\" was accepted");
            } catch (\Exception $e) {
                $this->assertStringContainsString('Invalid orderBy', $e->getMessage(), $orderBy);
            }
        }
    }

    public function testOnlyVisiblePropertiesAreInJson(): void
    {
        $json = json_encode(DbItem::getOne(1), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('password', $json);
        $this->assertStringContainsString('"title":"b"', $json);
    }

    public function testQueryLogHasValuesAndMasksPassword(): void
    {
        Connection::enableQueryLog();
        try {
            $item = new DbItem();
            $item->title = '<b>x</b>';
            $item->password = 'secret-hash';
            $item->save();
            $insert = array_values(array_filter(Connection::getQueryLog(), fn($q) => str_starts_with($q, 'INSERT')))[0];
            $this->assertStringContainsString("'<b>x</b>'", $insert);
            $this->assertStringContainsString("'***'", $insert);
            $this->assertStringNotContainsString('secret-hash', $insert);
        } finally {
            Connection::enableQueryLog(false);
        }
    }

    public function testLimitAsParameter(): void
    {
        // the values are bound with their types, so LIMIT ? gets a number, not the text '1'
        $this->assertCount(1, DbItem::executeRawSQL('SELECT * FROM `test_items` ORDER BY `id` LIMIT ?', [1]));
        $this->assertCount(2, DbItem::executeRawSQL('SELECT * FROM `test_items` LIMIT :n', ['n' => 2]));
    }

    public function testGetOneOrFailAndDeleteOfMissingRecord(): void
    {
        $this->assertSame('b', DbItem::getOneOrFail(1)->title);
        try {
            DbItem::getOneOrFail(999);
            $this->fail('No exception for a missing record');
        } catch (ModelNotFoundException $e) {
            $this->assertSame(404, HttpException::from($e)->getCode(), 'a missing record is the error 404');
        }

        $item = DbItem::getOne(1);
        Connection::getInstance()->exec('DELETE FROM `test_items` WHERE `id` = 1');   // deleted by somebody else
        $this->expectException(ModelNotFoundException::class);
        $item->delete();
    }

    public function testRelatedWithDifferentConditions(): void
    {
        $db = Connection::getInstance();
        $db->exec('DROP TEMPORARY TABLE IF EXISTS `test_notes`');
        $db->exec('CREATE TEMPORARY TABLE `test_notes` (`id` INT AUTO_INCREMENT PRIMARY KEY, `dbItemId` INT, '
            . '`approved` TINYINT(1))');
        $db->exec('INSERT INTO `test_notes` (`dbItemId`, `approved`) VALUES (1, 1), (1, 0), (1, 1), (2, 1)');
        $item = DbItem::getAll(orderBy: '`id`')[0];
        // each condition is loaded separately (the cache used to return the result of the first call)
        $this->assertCount(2, $item->getAllRelated(DbNote::class, where: '`approved` = ?', whereParams: [1]));
        $this->assertCount(3, $item->getAllRelated(DbNote::class));
        $this->assertCount(1, $item->getAllRelated(DbNote::class, where: '`approved` = ?', whereParams: [0]));
    }
}

class DbNote extends Model
{
    protected static ?string $tableName = 'test_notes';

    public ?int $id = null;
    public ?int $dbItemId = null;
    public ?bool $approved = null;
}
