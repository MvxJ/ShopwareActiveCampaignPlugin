<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Integration\Contact;

use Mvx\ActiveCampaign\Contact\Tag\Remote\TagResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Five worker processes resolve the same new tag at the same time against one fake ActiveCampaign
 * (shared file, slow searches) with a shared flock store: exactly one tag is created and every
 * worker gets its id. Does not need the shop kernel.
 */
#[CoversClass(TagResolver::class)]
final class TagResolverConcurrencyTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/mvx-ac-tags-' . bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->dir . '/lock');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testParallelWorkersCreateTheTagOnce(): void
    {
        $tagsFile = $this->dir . '/tags.json';
        $processes = [];
        for ($i = 0; $i < 5; ++$i) {
            $process = new Process([\PHP_BINARY, __DIR__ . '/bin/tag-worker.php', $this->dir . '/lock', $tagsFile, 'shopware:VIP']);
            $process->setTimeout(60);
            $process->start();
            $processes[] = $process;
        }

        $ids = [];
        foreach ($processes as $process) {
            $process->wait();
            static::assertTrue($process->isSuccessful(), $process->getErrorOutput() . $process->getOutput());
            $ids[] = trim($process->getOutput());
        }

        $tags = json_decode((string) file_get_contents($tagsFile), true);
        static::assertSame(['1' => 'shopware:VIP'], $tags);
        static::assertSame(['1', '1', '1', '1', '1'], $ids);
    }
}
