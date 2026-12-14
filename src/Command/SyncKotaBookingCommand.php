<?php

namespace App\Command;

use App\Repository\ShowRepository;
use App\Service\KotaAvailabilitySynchronizer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:kota:sync-booking',
    description: 'Synchronise les réservations billeteries depuis Kota (Quotas).',
)]
class SyncKotaBookingCommand extends Command
{
    public function __construct(
        private readonly KotaAvailabilitySynchronizer $synchronizer,
        private readonly ShowRepository $shows,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('show-id', null, InputOption::VALUE_REQUIRED, 'ID local du spectacle à synchroniser');
        $this->addOption('kota-show-id', null, InputOption::VALUE_REQUIRED, 'ID Kota du spectacle à synchroniser');
        $this->addOption('all', null, InputOption::VALUE_NONE, 'Synchroniser tous les spectacles liés à Kota, même sans date future');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $showId = $input->getOption('show-id');
        $kotaShowId = $input->getOption('kota-show-id');
        $started = time();

        if (null !== $showId) {
            $show = $this->shows->find((int) $showId);
            if (null === $show) {
                $io->error(sprintf('Spectacle local #%s introuvable.', $showId));

                return Command::FAILURE;
            }
            $this->synchronizer->syncShow($show);
            $io->success(sprintf('Spectacle #%s synchronisé depuis Kota en %d s.', $showId, time() - $started));

            return Command::SUCCESS;
        }

        if (null !== $kotaShowId) {
            $snapshot = $this->synchronizer->syncByKotaShowId((int) $kotaShowId);
            if (null === $snapshot) {
                $io->warning(sprintf('Aucun spectacle local lié à Kota #%s.', $kotaShowId));

                return Command::SUCCESS;
            }
            $io->success(sprintf('Kota show #%s synchronisé en %d s.', $kotaShowId, time() - $started));

            return Command::SUCCESS;
        }

        $onlyUpcoming = !(bool) $input->getOption('all');
        $count = $this->synchronizer->syncAll($onlyUpcoming);
        $io->success(sprintf('%d spectacle(s) synchronisé(s) depuis Kota en %d s.%s', $count, time() - $started, $onlyUpcoming ? ' (spectacles liés avec dates futures uniquement)' : ''));

        return Command::SUCCESS;
    }
}
