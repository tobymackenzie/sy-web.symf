<?php
namespace TJM\SyWeb\Tests;
use Symfony\Component\Console\Output\OutputInterface;
use TJM\SyWeb\App;
use TJM\SyWeb\Tests\Src\FooCommand;
use TJM\SyWeb\Tests\Src\ResponseKernel;
use PHPUnit\Framework\TestCase;

class ResponseTest extends TestCase{
	static protected $projectPath = __DIR__ . '/tmp';
	protected App $app;
	public function setUp(): void{
		chdir(__DIR__);
		mkdir(self::$projectPath);
		$this->app = new App([
			'debug'=> false,
			'kernel'=> ResponseKernel::class,
			'paths'=> [
				'project'=> self::$projectPath,
			],
		]);
	}
	public function tearDown(): void{
		passthru('rm -r ' . __DIR__ . '/tmp*');
	}
	public function testHomeResponse(){
		$response = $this->app->getResponse('/');
		$this->assertEquals('foo', $response->getContent());
		$this->assertEquals(200, $response->getStatusCode());
	}
	public function testNotFound(){
		//-! shows error log, not sure how to get rid of that
		$response = $this->app->getResponse('/404');
		$this->assertStringContainsStringIgnoringCase('Not Found', $response->getContent());
		$this->assertEquals(404, $response->getStatusCode());
	}
	public function testConsole(){
		$this->app->addCommand(new FooCommand());
		$out = $this->app->getConsoleOutput('foo -vv');
		$this->assertEquals("bar\n", $out->fetch());
		$this->assertEquals(OutputInterface::VERBOSITY_VERY_VERBOSE, $out->getVerbosity());
	}
}
