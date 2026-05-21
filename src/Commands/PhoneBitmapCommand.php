<?php

declare(strict_types=1);

namespace WickedByte\App\Commands;

use Redis;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use WickedByte\App\Examples\PhoneBitmap;

#[AsCommand(
    name: 'phone-bitmap',
    description: 'Demonstrate the Do-Not-Call bitmap pattern from Slide 26.',
)]
final class PhoneBitmapCommand extends Command
{
    private const array SAMPLE_LISTED = [
        '5125550042',
        '5125550043',
        '5125550100',
        '2125550100',
    ];

    public function __construct(private readonly Redis $redis)
    {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('number', InputArgument::OPTIONAL, '10-digit phone number to check.');
        $this->addOption('prefix', null, InputOption::VALUE_REQUIRED, 'Redis key prefix.', 'demo:dnc');
        $this->addOption('seed', null, InputOption::VALUE_NONE, 'Seed the bitmap with a few sample numbers first.');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $prefix = $input->getOption('prefix');
        \assert(\is_string($prefix));

        $bitmap = new PhoneBitmap($this->redis, $prefix);

        if ((bool) $input->getOption('seed')) {
            foreach (self::SAMPLE_LISTED as $sample) {
                $bitmap->add($sample);
            }
            $output->writeln(sprintf('<info>Seeded</info> %d sample numbers.', count(self::SAMPLE_LISTED)));
        }

        $number = $input->getArgument('number');
        if (!\is_string($number) || $number === '') {
            $output->writeln('<comment>No number supplied; nothing to check.</comment>');
            return self::SUCCESS;
        }

        $listed = $bitmap->isListed($number);
        $verdict = $listed ? '<comment>LISTED — do not call</comment>' : '<info>NOT LISTED — call OK</info>';
        $output->writeln(sprintf('%s  %s', $number, $verdict));

        return self::SUCCESS;
    }
}
