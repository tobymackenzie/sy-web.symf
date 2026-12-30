Symfony Web
===========

Base classes / functionality on top of Symfony components for creating a Symfony based web project.  Helps managing the paths and bundles set up before Symfony config is loaded through simple array configuration and holding some common boilerplate code.

Install with `composer install 'tjm/sy-web'`.

A minimal php file to run both web and console app can be something like:

``` php
<?php
use TJM\SyWeb\App;
require(__DIR__ . '/../vendor/autoload.php');
App::create([
	'bundles'=> [
		'@standard',
		'TJM\WikiBlog\TJMWikiBlogBundle',
		'TJM\WikiSiteBundle\TJMWikiSiteBundle',
	],
	'paths'=> [
		'project'=> __DIR__ . '/..',
	],
])();
```

where that is in a `src/index.php` in the project directory and the project directory is set up in the standard Symfony directory structure, eg something like:

```
bin/console@ -> ../src/index.php
dist/index.php@ -> ../src/index.php
composer.json
config/config.yml
config/config_dev.yml
config/routing.yml
src/Controller.php
src/index.php
templates/index.html.twig
var/cache/…
var/logs/…
vendor/…
```
