<?php
namespace TJM\SyWeb;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Debug\Debug as OldDebug;
use Symfony\Component\ErrorHandler\Debug;

class App{
	//--global instance for testing
	static public ?self $global;
	//==config
	protected array $bundlesList = ['@standard'];
	//--whether to enable Symfony debugging or not
	protected bool $debug;
	//--environment for Symfony kernel
	protected string $environment;
	//--whether app is being run as a CLI application
	protected bool $isCli;
	//--class to use when calling `createKernel()`
	protected string $kernelClass = 'TJM\SyWeb\Kernel';
	//--name of app, as used for logs, front controller, etc
	protected $name;
	//--collection of paths to be used in early lifecycle
	protected array $paths = [];

	//==objects
	//--console application instance
	protected Application $consoleApp;
	protected Kernel $kernel;

	public function __construct(array $opts = []){
		$opts = array_merge($this->getDefaultOptions(), $opts);

		//--config
		$this->set($opts);

		//--operation
		if(isset($opts['run']) && $opts['run']){
			$this->run();
		}
	}
	static public function create(array $opts = []){
		$app = new self($opts);
		if(defined('PHPUNIT_COMPOSER_INSTALL')){
			self::$global = $app;
		}
		return $app;
	}
	public function set(array $opts = []){
		if(isset($opts['bundles'])){
			$this->setBundlesList($opts['bundles']);
		}
		if(isset($opts['debug'])){
			$this->setDebug($opts['debug']);
		}
		if(isset($opts['environment'])){
			$this->setEnvironment($opts['environment']);
		}
		if(isset($opts['isCli'])){
			$this->isCli = $opts['isCli'];
		}
		if(isset($opts['kernel'])){
			if(is_object($opts['kernel'])){
				$this->setKernel($opts['kernel']);
			}else{
				$this->setKernelClass($opts['kernel']);
			}
		}
		if(isset($opts['name'])){
			$this->setName($opts['name']);
		}
		if(isset($opts['paths'])){
			$this->mergeInPaths($opts['paths']);
		}

		return $this;
	}

	/*=====
	==operation
	=====*/
	/*
	Method: initBundles
	Instantiates bundles and returns them as Array for Symfony's kernel.  Override to change which bundles are loaded.
	*/
	public function initBundles(?array $bundles = null){
		if(!$bundles){
			$bundles = $this->bundlesList;
		}
		$initedBundles = [];
		foreach($bundles as $key=> $value){
			//--allow arrays like symfony 4
			if(is_string($key) && is_array($value)){
				if(!in_array($this->getEnvironment(), $value) && $value !== 'all'){
					continue;
				}
				$bundle = $key;
			}else{
				$bundle = $value;
			}
			if(is_object($bundle)){
				$initedBundles[] = $bundle;
			}elseif($bundle === '@standard'){
				$initedBundles = array_merge($initedBundles, $this->initStandardEditionBundles());
			}elseif(class_exists($bundle)){
				$initedBundles[] = new $bundle();
			}
		}
		return $initedBundles;
	}

	/*
	Method: initStandardEditionBundles
	Instantiates Standard Edition bundles and returns them as Array for Symfony's kernel.
	*/
	protected function initStandardEditionBundles(){
		$bundles = [
			//--standard
			//---framework
			'Symfony\Bundle\FrameworkBundle\FrameworkBundle',
			//---standard symfony
			'Symfony\Bundle\SecurityBundle\SecurityBundle',
			'Symfony\Bundle\TwigBundle\TwigBundle',
			'Symfony\Bundle\MonologBundle\MonologBundle',
			'Symfony\Bundle\SwiftmailerBundle\SwiftmailerBundle',
			'Doctrine\Bundle\DoctrineBundle\DoctrineBundle',
			'Sensio\Bundle\FrameworkExtraBundle\SensioFrameworkExtraBundle',
		];

		if(in_array($this->getEnvironment(), ['dev', 'test'])) {
			$bundles[] = 'Symfony\Bundle\WebProfilerBundle\WebProfilerBundle';
			$bundles[] = 'Sensio\Bundle\DistributionBundle\SensioDistributionBundle';
			$bundles[] = 'Sensio\Bundle\GeneratorBundle\SensioGeneratorBundle';
		}
		return $this->initBundles($bundles);
	}
	public function createConsoleApp(){
		return new Application($this->getKernel());
	}
	public function createKernel(?string $class = null, ?array $opts = null, ?bool $debug = null){
		if(!$class){
			$class = $this->getKernelClass();
		}
		if(!$opts){
			$opts = $this;
		}
		if(is_a($class, 'TJM\SyWeb\Kernel', true)){
			return new $class($opts);
		}else{
			return new $class(is_object($opts) ? $opts->getEnvironment() : $opts, $debug ?? $opts->getDebug());
		}
	}
	protected function enableDebug(){
		if(class_exists(Debug::class)){
			Debug::enable();
		}elseif(class_exists(OldDebug::class)){
			OldDebug::enable();
		}
	}

	/*
	Method: run
	Run application
	*/
	public function run(array $opts = []){
		if($this->isCli()){
			return $this->runConsole($opts);
		}else{
			return $this->runWeb($opts);
		}
	}
	public function __invoke(array $opts = []){
		return $this->run($opts);
	}

	/*
	Method: runConsole
	Run console application
	*/
	public function runConsole(){
		set_time_limit(0);
		$input = new ArgvInput();
		$envArg = $input->getParameterOption(['--env', '-e'], null);
		if(isset($envArg)){
			$this->setEnvironment($envArg);
		}
		if($this->getDebug() && $input->hasParameterOption(['--no-debug'])){
			$this->setDebug(false);
		}elseif(!$this->getDebug() && $input->hasParameterOption(['--debug'])){
			$this->setDebug(true);
		}
		$this->getConsoleApp()->run($input);
		return $this;
	}

	/*
	Method: runWeb
	Run web application
	*/
	public function runWeb(array $opts = []){
		if(!$this->isAllowedToRunWeb()){
			header('HTTP/1.0 403 Forbidden');
			exit('You are not allowed to access this file. Check App for more information.');
		}
		if($this->getDebug()){
			$this->enableDebug();
		}
		static::processRequest($this->getKernel(), $opts);
		return $this;
	}

	/*
	Method: processRequest
	Process a request in the standard edition fashion.
	Parameters:
		kernel(KernelInterface): application kernel
		options(Map):
			request(Request): specify an alternative request to process
	*/
	static public function processRequest(Kernel $kernel, array $opts = []){
		if(isset($opts['request'])){
			$request = $opts['request'];
		}else{
			$request = Request::createFromGlobals();
		}
		$response = $kernel->handle($request);
		$response->send();
		$kernel->terminate($request, $response);
	}

	/*
	Method: getResponse
	Return response for request or path, mainly for CLI usage
	-! Do we want to use this for `runWeb()`?
	*/
	public function getResponse($request = null) :Response{
		if(empty($request)){
			$request = Request::createFromGlobals();
		}elseif(is_string($request)){
			$request = Request::create($request);
		}
		return $this->getKernel()->handle($request);
	}

	/*=====
	==config
	=====*/
	/*
	Method: isAllowedToRunWeb
	Check if we're allowed to run web.  Override for custom handling.
	*/
	protected function isAllowedToRunWeb(){
		return true;
	}
	public function setBundlesList($bundles){
		$this->bundlesList = $bundles;
		return $this;
	}
	protected function isCli(){
		if(!isset($this->isCli)){
			$this->isCli = (php_sapi_name() == 'cli');
		}
		return $this->isCli;
	}
	/*
	Method: getConfigPath
	Get path to symfony config file.
	*/
	public function getConfigPath(?string $env = null){
		if(!$env){
			$env = $this->getEnvironment();
		}
		return $this->getPath('config.' . $env);
	}

	/*
	Method: getDefaultOptions
	Get default options for constructor.  Override to set default options.
	*/
	protected function getDefaultOptions(){
		return [];
	}
	public function getDebug(){
		if(!isset($this->debug)){
			if(getenv('APP_DEBUG') !== false){
				$this->debug = getenv('APP_DEBUG');
			}elseif(getenv('SYMFONY_DEBUG') !== false){
				$this->debug = getenv('SYMFONY_DEBUG');
			}else{
				$this->debug = ($this->getEnvironment() !== 'prod');
			}
		}
		return $this->debug;
	}
	public function setDebug(bool $debug){
		$this->debug = $debug;
		return $this;
	}
	public function getEnvironment(){
		if(!isset($this->environment)){
			if(getenv('APP_ENV') !== false){
				$this->environment = getenv('APP_ENV');
			}elseif(getenv('SYMFONY_ENV') !== false){
				$this->environment = getenv('SYMFONY_ENV');
			}elseif(defined(__NAMESPACE__ . '\ENVIRONMENT')){
				$this->environment = constant(__NAMESPACE__ . '\ENVIRONMENT');
			}elseif($this->isCli()){
				$this->environment = 'dev';
			}else{
				$this->environment = 'prod';
			}
		}
		return $this->environment;
	}
	public function setEnvironment(string $environment){
		$this->environment = $environment;
		return $this;
	}
	public function getKernelClass(){
		return $this->kernelClass;
	}
	public function setKernelClass(string $class){
		$this->kernelClass = $class;
		return $this;
	}
	public function getName(){
		return $this->name;
	}
	protected function setName(string $value){
		$this->name = $value;
		return $this;
	}
	public function addPaths(array $paths){
		foreach($paths as $name=> $path){
			if(!$this->hasPath($name)){
				$this->setPath($name, $path);
			}
		}
		return $this;
	}
	public function getPath(string $name){
		if($this->hasPath($name)){
			return $this->paths[$name];
		}else{
			//--default paths
			switch($name){
				case 'config':
					$path = $this->getPath('app') . '/config';
				break;
				case 'project':
					if($this->hasPath('app')){
						$path = $this->getPath('app') . '/..';
					}else{
						$path = ($this->isCli())
							? exec('pwd')
							: $_SERVER['DOCUMENT_ROOT'] . '/..'
						;
					}
				break;
				case 'app':
					$path = $this->getPath('project') . '/app';
				break;
				case 'cache':
					$path = $this->getPath('var') . '/cache';
				break;
				case 'cache.env':
					$path = $this->getPath('cache.' . $this->getEnvironment());
				break;
				case 'logs':
					$path = $this->getPath('var') . '/logs' . ($this->getName() ? '/' . $this->getName() : '');
				break;
				case 'PHPCLI':
					$path = "/usr/bin/env php";
				break;
				case 'src':
					$path = $this->getPath('project') . "/src";
				break;
				case 'var':
					$path = $this->getPath('project') . '/var';
				break;
				case 'vendor':
					$path = $this->getPath('project') . "/vendor";
				break;
				default:
					if(preg_match('/^cache\.([\w-]+)/', $name, $matches)){
						$path = $this->getPath('cache') . '/' . ($this->getName() ? $this->getName() . '.' : '') . $matches[1];
					}elseif(preg_match('/^config\.([\w-]+)$/', $name, $matches)){
						$path = $this->getPath('config') . '/config_' . $matches[1] . '.yml';
					}
				break;
			}
			if(isset($path)){
				$this->setPath($name, $path);
				return $path;
			}else{
				return null;
			}
		}
	}
	public function hasPath(string $name){
		return (isset($this->paths[$name]));
	}
	protected function mergeInPaths(array $paths){
		$this->paths = array_merge($this->paths, $paths);
		return $this;
	}
	public function setPath(string $name, $value){
		$this->paths[$name] = $value;
		return $this;
	}
	public function setPaths(array $paths){
		$this->paths = $paths;
		return $this;
	}

	/*=====
	==objects
	=====*/
	public function getConsoleApp(){
		if(!$this->hasConsoleApp()){
			$this->setConsoleApp($this->createConsoleApp());
		}
		return $this->consoleApp;
	}
	public function hasConsoleApp(){
		return (isset($this->consoleApp));
	}
	public function setConsoleApp(Application $consoleApp){
		$this->consoleApp = $consoleApp;
		return $this;
	}
	public function getKernel(){
		if(!$this->hasKernel()){
			$this->setKernel($this->createKernel());
		}
		return $this->kernel;
	}
	public function hasKernel(){
		return (isset($this->kernel));
	}
	public function setKernel(Kernel $kernel){
		$this->kernel = $kernel;
		return $this;
	}
}
