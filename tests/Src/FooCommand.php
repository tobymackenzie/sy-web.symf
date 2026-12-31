<?php
namespace TJM\SyWeb\Tests\Src;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class FooCommand extends Command{
	protected function configure(): void{
		$this->setName('foo');
	}
	protected function execute(InputInterface $input, OutputInterface $output): int{
		$output->writeln('bar');
		return 0;
	}
}
