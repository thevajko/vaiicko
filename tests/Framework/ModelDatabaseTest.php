<?php

namespace Tests\Framework;

use Framework\Core\Model;
use Framework\DB\Connection;
use PHPUnit\Framework\TestCase;

class DbItem extends Model
{
    protected static ?string $tableName = 'test_items';
    protected static ?array $fillable = ['title'];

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

    public function testPasswordIsNotInJson(): void
    {
        $json = json_encode(DbItem::getOne(1));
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
}
