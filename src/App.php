<?php
namespace TJM\SyWeb;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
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
	protected Application $console;
	protected Kernel $kernel;

	public function __construct(array $opts = []){
		$this->set($opts);
		if(isset($opts['run']) && $opts['run']){
			$this->run();
		}
	}
	static public function create(array $opts = []): App{
		$app = new self($opts);
		if(defined('PHPUNIT_COMPOSER_INSTALL')){
			self::$global = $app;
		}
		return $app;
	}
	public function set(array $opts = []): App{
		if(isset($opts['bundles'])){
			$this->setBundlesList($opts['bundles']);
		}
		if(isset($opts['debug'])){
			$this->setDebug($opts['debug']);
		}
		if(isset($opts['environment']) || isset($opts['env'])){
			$this->setEnvironment($opts['environment'] ?? $opts['env']);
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
		//--allow setting our timezone for this request only, unsure if ini would cause problems elsewhere
		if(isset($opts['timezone']) || isset($opts['tz'])){
			date_default_timezone_set($opts['timezone'] ?? $opts['tz']);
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
	public function initBundles(?array $bundles = null): array{
		$initedBundles = [];
		foreach($bundles ?? $this->bundlesList as $key=> $value){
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
				$initedBundles = array_merge($initedBundles, $this->initStandardBundles());
			}elseif(class_exists($bundle)){
				$initedBundles[] = new $bundle();
			}
		}
		return $initedBundles;
	}

	/*
	Method: initStandardBundles
	Instantiates fairly minimal set of bundles and returns them as Array for Symfony's kernel.  Will only be instatiated if it is installed, so a more minimal setup won't break.
	*/
	protected function initStandardBundles(): array{
		return $this->initBundles([
			'Symfony\Bundle\FrameworkBundle\FrameworkBundle',
			'Symfony\Bundle\TwigBundle\TwigBundle',
			'Symfony\Bundle\MonologBundle\MonologBundle',
			'TJM\SySite\TJMSySiteBundle',
			'Symfony\Bundle\DebugBundle\DebugBundle'=> ['dev', 'test'],
			'Symfony\Bundle\WebProfilerBundle\WebProfilerBundle'=> ['dev', 'test'],
		]);
	}

	/*
	Method: run
	Run application
	*/
	public function run($a = null, $b = null){
		if($this->isCli()){
			return $this->runConsole($a, $b);
		}else{
			return $this->runWeb($a);
		}
	}
	public function __invoke($a = null, $b = null){
		return $this->run($a, $b);
	}

	/*
	Method: runConsole
	Run console application
	*/
	public function runConsole($input = null, $output = null): OutputInterface{
		$output = $this->getConsoleOutput($input, $output ?? null);
		return $output;
	}
	public function getConsoleOutput($input = null, $output = true): OutputInterface{
		set_time_limit(0);
		if(empty($input)){
			$input = new ArgvInput();
		}elseif(is_array($input)){
			$input = new ArrayInput($input);
		}elseif(is_string($input)){
			$input = new StringInput($input);
		}
		//--passing `true` to output means we want to capture it in `BufferedOutput` for outside use
		if($output === true){
			$output = new BufferedOutput();
		}
		if($output instanceof BufferedOutput){
			$this->getConsole()->setAutoExit(false);
		}
		$envArg = $input->getParameterOption(['--env', '-e'], null);
		if(isset($envArg)){
			$this->setEnvironment($envArg);
		}
		if($this->getDebug() && $input->hasParameterOption(['--no-debug'])){
			$this->setDebug(false);
		}elseif(!$this->getDebug() && $input->hasParameterOption(['--debug'])){
			$this->setDebug(true);
		}
		$this->getConsole()->run($input, $output);
		return $output;
	}

	/*
	Method: runWeb
	Run web application
	*/
	public function runWeb($request = null): Response{
		if($this->getDebug()){
			if(class_exists(Debug::class)){
				Debug::enable();
			}elseif(class_exists(OldDebug::class)){
				OldDebug::enable();
			}
		}
		$request = $this->getRequest($request);
		$response = $this->getResponse($request);
		$response->send();
		$this->getKernel()->terminate($request, $response);
		return $response;
	}
	protected function getRequest($request = null) :Request{
		if(empty($request)){
			$request = Request::createFromGlobals();
		}elseif($request instanceof Request){
		}else{
			$request = Request::create($request);
		}
		return $request;
	}
	/*
	Method: getResponse
	Return response for request or path, public mainly for CLI usage
	*/
	public function getResponse($request = null): Response{
		return $this->getKernel()->handle($this->getRequest($request));
	}

	/*=====
	==config
	=====*/
	public function setBundlesList($bundles): App{
		$this->bundlesList = $bundles;
		return $this;
	}
	protected function isCli(): bool{
		if(!isset($this->isCli)){
			$this->isCli = (php_sapi_name() == 'cli');
		}
		return $this->isCli;
	}
	public function getDebug(): bool{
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
	public function setDebug(bool $debug): App{
		$this->debug = $debug;
		return $this;
	}
	public function getEnvironment(): string{
		if(!isset($this->environment)){
			if(getenv('APP_ENV') !== false){
				$this->environment = getenv('APP_ENV');
			}elseif(getenv('SYMFONY_ENV') !== false){
				$this->environment = getenv('SYMFONY_ENV');
			}elseif(defined(__NAMESPACE__ . '\ENVIRONMENT')){
				$this->environment = constant(__NAMESPACE__ . '\ENVIRONMENT');
			}else{
				$this->environment = $this->isCli() ? 'dev' : 'prod';
			}
		}
		return $this->environment;
	}
	public function setEnvironment(string $environment): App{
		$this->environment = $environment;
		return $this;
	}
	public function getKernelClass(): string{
		return $this->kernelClass;
	}
	public function setKernelClass(string $class): App{
		$this->kernelClass = $class;
		return $this;
	}
	public function getName(): ?string{
		return $this->name;
	}
	protected function setName(string $value): App{
		$this->name = $value;
		return $this;
	}
	public function addPaths(array $paths): App{
		foreach($paths as $name=> $path){
			if(!$this->hasPath($name)){
				$this->setPath($name, $path);
			}
		}
		return $this;
	}
	public function getPath(string $name = 'project'): ?string{
		if($this->hasPath($name)){
			return $this->paths[$name];
		}else{
			//--default paths
			switch($name){
				case 'config':
					$path = $this->getPath('app') . '/config';
				break;
				case 'project':
					$path = ($this->isCli())
						? exec('pwd')
						: $_SERVER['DOCUMENT_ROOT'] . '/..'
					;
				break;
				case 'app':
					$path = $this->getPath('project');
				break;
				case 'cache':
					$path = $this->getPath('var') . '/cache';
				break;
				case 'cache.env':
					$path = $this->getPath('cache.' . $this->getEnvironment());
				break;
				case 'dist':
					$path = $this->getPath('var') . '/dist';
				break;
				case 'dist.env':
					$path = $this->getPath('var') . '/dist/' . $this->getEnvironment();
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
	/*
	Method: getConfigPath
	Get path to symfony config file.
	*/
	public function getConfigPath(?string $env = null): ?string{
		return $this->getPath('config.' . ($env ?? $this->getEnvironment()));
	}

	public function hasPath(string $name): bool{
		return (isset($this->paths[$name]));
	}
	protected function mergeInPaths(array $paths): App{
		$this->paths = array_merge($this->paths, $paths);
		return $this;
	}
	public function setPath(string $name, $value): App{
		$this->paths[$name] = $value;
		return $this;
	}
	public function setPaths(array $paths): App{
		$this->paths = $paths;
		return $this;
	}

	/*=====
	==objects
	=====*/
	public function addCommand(Command $command): App{
		$this->getConsole()->add($command);
		return $this;
	}
	protected function createConsole(): Application{
		return new Application($this->getKernel());
	}
	protected function getConsole(): Application{
		if(!$this->hasConsole()){
			$this->setConsole($this->createConsole());
		}
		return $this->console;
	}
	protected function hasConsole(): bool{
		return (isset($this->console));
	}
	public function setConsole(Application $console): App{
		$this->console = $console;
		return $this;
	}
	public function createKernel(?string $class = null, ?array $opts = null, ?bool $debug = null): Kernel{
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
	public function getKernel(): Kernel{
		if(!$this->hasKernel()){
			$this->setKernel($this->createKernel());
		}
		return $this->kernel;
	}
	public function hasKernel(): bool{
		return (isset($this->kernel));
	}
	public function recreateKernel(?array $conf = null, ?string $class = null, ?array $opts = null, ?bool $debug = null): Kernel{
		if(!empty($conf)){
			$this->set($conf);
		}
		$this->setKernel($this->createKernel($class, $opts, $debug));
		return $this->getKernel();
	}
	public function setKernel(Kernel $kernel): App{
		$this->kernel = $kernel;
		return $this;
	}

	//--through access to kernel items
	public function getContainer(){
		return $this->getKernel()->getContainer();
	}
	public function getParameter(string $name){
		return $this->getContainer()->getParameter($name);
	}
	public function getService(string $name){
		return $this->getContainer()->get($name);
	}
}
