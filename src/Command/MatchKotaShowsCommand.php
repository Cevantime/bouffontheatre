<?php

namespace App\Command;

use App\Entity\Show;
use App\Kota\KotaClient;
use App\Repository\ShowRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:kota:match-shows',
    description: 'Associe les spectacles locaux aux spectacles Kota (remplit kotaShowId).',
)]
class MatchKotaShowsCommand extends Command
{
    public function __construct(
        private readonly KotaClient $kota,
        private readonly ShowRepository $shows,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Enregistre les correspondances trouvées (sinon simulation).')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Réévalue aussi les spectacles qui ont déjà un kotaShowId.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $apply = (bool) $input->getOption('apply');
        $force = (bool) $input->getOption('force');

        if (!$this->kota->isConfigured()) {
            $io->error('KOTA_API_BASE_URL / KOTA_API_TOKEN non configurés.');

            return Command::FAILURE;
        }

        $kotaShows = $this->fetchAllKotaShows();
        if ([] === $kotaShows) {
            $io->warning('Aucun spectacle trouvé côté Kota.');

            return Command::SUCCESS;
        }

        $byNormalizedTitle = [];
        foreach ($kotaShows as $kotaShow) {
            $title = isset($kotaShow['title']) && is_string($kotaShow['title']) ? $kotaShow['title'] : null;
            $id = isset($kotaShow['id']) && is_numeric($kotaShow['id']) ? (int) $kotaShow['id'] : null;
            if (null === $title || null === $id) {
                continue;
            }
            $byNormalizedTitle[$this->normalize($title)][] = ['id' => $id, 'title' => $title];
        }

        $rows = [];
        $updated = 0;
        foreach ($this->shows->findAll() as $show) {
            if (!$show instanceof Show) {
                continue;
            }
            if (!$force && null !== $show->getKotaShowId()) {
                continue;
            }

            $candidates = $this->findCandidates($show, $byNormalizedTitle);
            $localName = (string) $show->getName();

            if (1 === count($candidates)) {
                $match = $candidates[0];
                $rows[] = [$show->getId(), $localName, $match['id'], $match['title'], $apply ? 'associé' : 'à associer'];
                if ($apply) {
                    $show->setKotaShowId($match['id']);
                    ++$updated;
                }
                continue;
            }

            if (count($candidates) > 1) {
                $labels = implode(', ', array_map(static fn (array $c): string => sprintf('#%d %s', $c['id'], $c['title']), $candidates));
                $rows[] = [$show->getId(), $localName, '', $labels, 'ambigu'];
                continue;
            }

            $rows[] = [$show->getId(), $localName, '', '', 'aucun match'];
        }

        if ([] === $rows) {
            $io->success('Aucun spectacle local à traiter (tous déjà associés ? utilisez --force pour réévaluer).');

            return Command::SUCCESS;
        }

        $io->table(['ID local', 'Spectacle local', 'Kota ID', 'Spectacle Kota / note', 'Statut'], $rows);

        if ($apply) {
            $this->em->flush();
            $io->success(sprintf('%d spectacle(s) mis à jour.', $updated));
        } else {
            $io->note('Simulation uniquement. Relancez avec --apply pour enregistrer les correspondances.');
        }

        return Command::SUCCESS;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchAllKotaShows(): array
    {
        $payload = $this->kota->getShows(500);
        $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        $all = [];
        foreach ($items as $item) {
            if (is_array($item)) {
                $all[] = $item;
            }
        }

        return $all;
    }

    /**
     * @param array<string, list<array{id:int,title:string}>> $byNormalizedTitle
     * @return list<array{id:int,title:string}>
     */
    private function findCandidates(Show $show, array $byNormalizedTitle): array
    {
        $names = array_filter([
            $show->getName(),
            $show->getBilletreducTitle(),
        ], static fn (?string $v): bool => null !== $v && '' !== trim($v));

        $found = [];
        foreach ($names as $name) {
            $key = $this->normalize($name);
            foreach ($byNormalizedTitle[$key] ?? [] as $candidate) {
                $found[$candidate['id']] = $candidate;
            }
        }

        return array_values($found);
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if (false !== $ascii) {
            $value = $ascii;
        }
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return trim($value);
    }
}
