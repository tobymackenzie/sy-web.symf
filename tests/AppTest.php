<?php
namespace TJM\SyWeb\Tests;
use TJM\SyWeb\App;
use PHPUnit\Framework\TestCase;

class AppTest extends TestCase{
	public function testDebug(){
		$app = new App(['isCli'=> false]);
		$this->assertEquals(false, $app->getDebug());
		$app = new App(['isCli'=> false]);
		$app->setEnvironment('dev');
		$this->assertEquals(true, $app->getDebug());
	}
	public function testEnvironment(){
		$app = new App(['isCli'=> false]);
		$this->assertEquals('prod', $app->getEnvironment());
		$app->setEnvironment('dev');
		$this->assertEquals('dev', $app->getEnvironment());
		$app = new App(['environment'=> 'foo', 'isCli'=> false]);
		$this->assertEquals('foo', $app->getEnvironment());
		$app = new App(['env'=> 'bar', 'isCli'=> false]);
		$this->assertEquals('bar', $app->getEnvironment());
	}
	public function testPaths(){
		$app = new App();
		$this->assertEquals(realpath(__DIR__ . '/..'), realpath($app->getPath('project')));
		$this->assertEquals(realpath(__DIR__ . '/../src'), realpath($app->getPath('src')));
		$this->assertEquals(realpath(__DIR__ . '/../vendor'), realpath($app->getPath('vendor')));
		$this->assertEquals(null, $app->getPath('foo'));
		$app->setPath('foo', '/foo');
		$this->assertEquals('/foo', $app->getPath('foo'));
	}
	public function testSet(){
		$app = new App([
			'debug'=> true,
			'environment'=> 'foo',
			'isCli'=> false,
			'name'=> 'bar',
			'paths'=> [
				'foo'=> '/etc/foo',
			],
			'timezone'=> 'Pacific/Samoa',
		]);
		$this->assertEquals(true, $app->getDebug());
		$this->assertEquals('foo', $app->getEnvironment());
		$this->assertEquals('bar', $app->getName());
		$this->assertEquals('/etc/foo', $app->getPath('foo'));
		$this->assertEquals('Pacific/Samoa', date_default_timezone_get());
		//--alt
		$app = new App([
			'env'=> 'bar',
			'tz'=> 'America/New_York',
		]);
		$this->assertEquals('bar', $app->getEnvironment());
		$this->assertEquals('America/New_York', date_default_timezone_get());
	}
	public function testAppAccessFromKernel(){
		$app = new App();
		$this->assertSame($app, $app->getKernel()->getApp());
	}
}
