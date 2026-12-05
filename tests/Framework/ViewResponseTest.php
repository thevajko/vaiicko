<?php

namespace Tests\Framework;

use Framework\Core\App;
use Framework\Core\Config;
use Framework\Http\Responses\ViewResponse;
use PHPUnit\Framework\TestCase;

class ViewResponseTest extends TestCase
{
    public function testReservedNameInDataIsAnError(): void
    {
        // ['user' => ...] would be silently replaced by the logged-in user, so it is an error
        $app = (new \ReflectionClass(App::class))->newInstanceWithoutConstructor();
        $response = new ViewResponse($app, 'Home/index', ['user' => 'someone else']);
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"user"');
        (new \ReflectionMethod($response, 'generate'))->invoke($response);
    }

    public function testDataCannotChangeTheIncludedFile(): void
    {
        // extract() overwrites variables, so the data must not be able to replace the path of the view file
        $dir = sys_get_temp_dir() . '/vaiicko-views-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents("$dir/view.php", '<?php echo "view:" . $title;');
        file_put_contents("$dir/other.php", '<?php echo "OTHER FILE";');
        try {
            $app = (new \ReflectionClass(App::class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(App::class, 'config'))->setValue($app, new Config(viewsPath: $dir));
            $response = new ViewResponse($app, 'view', []);
            $render = new \ReflectionMethod($response, 'renderView');
            ob_start();
            try {
                $render->invoke($response, ['title' => 'ok', '__file' => "$dir/other.php", '__data' => [],
                    'file' => "$dir/other.php"], 'view.php');
            } finally {
                $output = ob_get_clean();
            }
            $this->assertSame('view:ok', $output);
        } finally {
            unlink("$dir/view.php");
            unlink("$dir/other.php");
            rmdir($dir);
        }
    }
}
