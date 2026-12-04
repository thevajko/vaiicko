<?php

namespace Tests\Framework;

use Framework\DB\Connection;
use Framework\DB\DebugStatement;
use PHPUnit\Framework\TestCase;

class DebugStatementTest extends TestCase
{
    protected function tearDown(): void
    {
        Connection::enableQueryLog(false);
    }

    public function testFillsPositionalParameters(): void
    {
        $this->assertSame(
            "SELECT * FROM `posts` WHERE `id`=5 AND `text`='it\\'s' AND `x` IS NULL OR `y`=?",
            DebugStatement::interpolate("SELECT * FROM `posts` WHERE `id`=? AND `text`=? AND `x` IS ? OR `y`=?", [5, "it's", null])
        );
    }

    public function testFillsNamedParametersWithOrWithoutColon(): void
    {
        $this->assertSame(
            "UPDATE `users` SET `login`='admin' WHERE `id`=1",
            DebugStatement::interpolate('UPDATE `users` SET `login`=:login WHERE `id`=:__pk', ['login' => 'admin', ':__pk' => 1])
        );
    }

    public function testMasksSensitiveParameters(): void
    {
        $sql = DebugStatement::interpolate(
            'INSERT INTO `users` (`login`,`password`,`api_token`) VALUES (:login,:password,:api_token)',
            ['login' => 'admin', 'password' => '$2y$10$hash', 'api_token' => 'abc']
        );
        $this->assertSame("INSERT INTO `users` (`login`,`password`,`api_token`) VALUES ('admin','***','***')", $sql);
    }

    public function testLeavesPlaceholdersInsideLiteralsAndIdentifiers(): void
    {
        $this->assertSame(
            "SELECT '?', \"a:b\", `c?` FROM t WHERE x=1",
            DebugStatement::interpolate("SELECT '?', \"a:b\", `c?` FROM t WHERE x=?", [1])
        );
    }

    public function testHtmlInValuesIsKeptForEscapingByTheOutput(): void
    {
        $this->assertSame(
            "SELECT 1 WHERE t='<script>alert(1)</script>'",
            DebugStatement::interpolate('SELECT 1 WHERE t=?', ['<script>alert(1)</script>'])
        );
    }

    public function testQueryLogIsRecordedOnlyWhenEnabled(): void
    {
        Connection::enableQueryLog(false);
        Connection::appendQueryLog('SELECT 1');
        $this->assertSame([], Connection::getQueryLog());

        Connection::enableQueryLog();
        Connection::appendQueryLog('SELECT 2');
        $this->assertSame(['SELECT 2'], Connection::getQueryLog());
    }
}
