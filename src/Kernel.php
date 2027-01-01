<?php
namespace TJM\SyWeb;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as Base;
use TJM\SyWeb\App;
class Kernel extends Base{
	protected App $app;
	public function __construct($appOrEnv = null, ?bool $debug = null){
		if($appOrEnv instanceof App){
			$app = $appOrEnv;
		}elseif(defined('PHPUNIT_COMPOSER_INSTALL')){
			$app = App::$global ?? new App();
		}else{
			$app = new App();
		}
		//--support symfony kernel interface.  We need a better way to go about this.  This is a stopgap
		if(is_string($appOrEnv)){
			$app->setEnvironment($appOrEnv);
		}
		if(isset($debug)){
			$app->setDebug($debug);
		}
		$this->app = $app;
		parent::__construct($app->getEnvironment(), $app->getDebug());
	}
	public function getApp(): App{
		return $this->app;
	}

	/*=====
	==kernel interface
	=====*/
	protected function build(ContainerBuilder $container){
		$container->set(App::class, $this->app);
	}
	public function registerBundles() :iterable{
		return $this->app->initBundles();
	}
	public function getCacheDir() :string{
		return $this->app->getPath('cache.' . $this->getEnvironment());
	}
	/**
	 * @return void
	 */
	public function registerContainerConfiguration(LoaderInterface $loader){
		$loader->load($this->app->getConfigPath($this->getEnvironment()));
	}
	protected function getKernelParameters() :array{
		$params = parent::getKernelParameters();
		$params['tjm.kernel.config_dir'] = $this->app->getPath('config');
		$params['tjm.kernel.var_dir'] = $this->app->getPath('var');
		return $params;
	}
	public function getLogDir() :string{
		return $this->app->getPath('logs');
	}
	public function getProjectDir() :string{
		return $this->app->getPath('project');
	}
	public function getRootDir(){
		if(!isset($this->rootDir)){
			$this->rootDir = $this->app->getPath('app');
		}
		return $this->rootDir;
	}
}
