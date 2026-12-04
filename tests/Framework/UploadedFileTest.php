<?php

namespace Tests\Framework;

use Framework\Http\UploadedFile;
use PHPUnit\Framework\TestCase;

class UploadedFileTest extends TestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    private function upload(string $content, int $error = UPLOAD_ERR_OK, string $name = 'file.png'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $content);
        $this->files[] = $path;
        return new UploadedFile(['name' => $name, 'type' => 'image/png', 'size' => strlen($content),
                                 'tmp_name' => $path, 'error' => $error]);
    }

    private static function png(): string
    {
        // A valid 1x1 PNG image
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
    }

    public function testMimeTypeIsDetectedFromContent(): void
    {
        $this->assertSame('image/png', $this->upload(self::png())->getMimeType());
        // The client claims image/png, but the content is PHP code
        $this->assertSame('text/x-php', $this->upload('<?php echo 1;', name: 'shell.png')->getMimeType());
    }

    public function testValidImage(): void
    {
        $this->assertNull($this->upload(self::png())->validate());
    }

    public function testPhpFileIsRejected(): void
    {
        $this->assertStringContainsString('not allowed', $this->upload('<?php echo 1;')->validate());
    }

    public function testMaxSize(): void
    {
        $this->assertStringContainsString('maximum allowed size', $this->upload(self::png())->validate(maxSize: 10));
    }

    public function testUploadError(): void
    {
        $file = $this->upload('', UPLOAD_ERR_INI_SIZE);
        $this->assertFalse($file->isOk());
        $this->assertStringContainsString('upload_max_filesize', $file->validate());
    }

    public function testCustomAllowedTypes(): void
    {
        $this->assertStringContainsString('not allowed', $this->upload(self::png())->validate(['application/pdf' => 'pdf']));
    }

    public function testStoreSafelyRejectsInvalidFileBeforeStoring(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('not allowed');
        $this->upload('<?php echo 1;')->storeSafely(sys_get_temp_dir());
    }

    public function testStoreSafelyFailsForFileThatWasNotUploaded(): void
    {
        // move_uploaded_file() accepts only files uploaded in the current request
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('cannot be stored');
        $this->upload(self::png())->storeSafely(sys_get_temp_dir());
    }
}
