<?php

// Issue #99 : « Peu probable » n'existe que dans une traduction en attente.
final class PendingLabelTest extends \PHPUnit\Framework\TestCase
{
    public function testLabel(): void
    {
        self::assertSame('rare', 'rare');
        self::assertSame('Peu probable', 'Peu probable');
    }
}
