<?php

namespace App\Controller\Api;

use App\Entity\MediaGallery;
use App\Entity\MediaGalleryItem;
use App\Entity\Show;
use App\Entity\User;
use App\Repository\ShowRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Sonata\MediaBundle\Model\MediaInterface;
use Sonata\MediaBundle\Model\MediaManagerInterface;
use Sonata\MediaBundle\Provider\MediaProviderInterface;
use Sonata\MediaBundle\Provider\Pool;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The shows of the site for the Quotas tool: look them up, read one, create one, change one, and add pictures to its
 * gallery. Reachable only with the Quotas token (see QuotasTokenHandler).
 *
 * Only what the tool knows is exposed: name, punchline, description, poster, gallery and owner. The rest of a show
 * (cast, press, links, sessions…) stays in the admin of the site. A show created here is public at once, as any show
 * of the site is: it has a banner (the picture it is given, cropped by the site like any banner) so that the pages
 * that list the shows can draw it.
 */
#[Route('/api/quotas')]
class ShowsApiController extends AbstractController
{
    private const MAX_PAGE_SIZE = 50;
    private const MAX_IMAGE_BYTES = 10 * 1024 * 1024;
    private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    private const PROVIDER = 'sonata.media.provider.image';
    private const CONTEXT = 'default';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ShowRepository $shows,
        private readonly UserRepository $users,
        private readonly MediaManagerInterface $mediaManager,
        private readonly Pool $pool,
    ) {
    }

    /** Query: q (part of the name), page (from 1), pageSize (at most 50). */
    #[Route('/shows', name: 'api_quotas_shows', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $size = min(self::MAX_PAGE_SIZE, max(1, $request->query->getInt('pageSize', 20)));

        $qb = $this->shows->createQueryBuilder('s');
        $term = trim((string) $request->query->get('q', ''));
        if ('' !== $term) {
            $qb->andWhere('s.name LIKE :term')->setParameter('term', '%'.addcslashes($term, '%_\\').'%');
        }
        $total = (int) (clone $qb)->select('COUNT(s.id)')->getQuery()->getSingleScalarResult();
        $rows = $qb->orderBy('s.name', 'ASC')->setFirstResult(($page - 1) * $size)->setMaxResults($size)->getQuery()->getResult();

        return $this->json([
            'shows' => array_map(fn (Show $show): array => $this->present($show, $request, false), $rows),
            'page' => $page,
            'pageCount' => max(1, (int) ceil($total / $size)),
            'total' => $total,
        ]);
    }

    #[Route('/shows/{id}', name: 'api_quotas_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function read(Show $show, Request $request): JsonResponse
    {
        return $this->json($this->present($show, $request, true));
    }

    /**
     * Body (multipart/form-data, or JSON without the file): name, punchline, description, ownerId and poster (the
     * file). Refused when a show has the name already.
     */
    #[Route('/shows', name: 'api_quotas_show_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $payload = $request->getPayload();

        $name = trim((string) $payload->get('name', ''));
        if ('' === $name || mb_strlen($name) > 255) {
            return $this->error('"name" is required (255 characters at most).', 422);
        }
        $punchline = $this->optionalText($payload->get('punchline'));
        if (null !== $punchline && mb_strlen($punchline) > 255) {
            return $this->error('"punchline" is 255 characters at most.', 422);
        }
        $owner = $this->users->find((int) $payload->get('ownerId', 0));
        if (!$owner instanceof User) {
            return $this->error('"ownerId" must be the id of a user of the site.', 422);
        }
        $file = $request->files->get('poster');
        if (!$file instanceof UploadedFile) {
            return $this->error('"poster" (an image file) is required.', 422);
        }
        if (null !== ($problem = $this->imageProblem($file))) {
            return $this->error($problem, 422);
        }
        if (null !== $this->shows->findOneBy(['name' => $name])) {
            return $this->error('A show is already called "'.$name.'".', 409);
        }

        $show = (new Show())->setName($name)->setOwner($owner)->setPunchline($punchline)->setDescription($this->optionalText($payload->get('description')));
        // The poster and the banner are two media of their own, so that each can be changed in the admin on its own.
        $show->setPoster($this->mediaFrom($file));
        $show->setBanner($this->mediaFrom($file));
        $this->em->persist($show);
        $this->em->flush();

        return $this->json($this->present($show, $request, true), 201);
    }

    /**
     * Body: name, punchline, description, poster (the file). A field that is not sent is left as it is. The slug (the
     * address of the page) does not follow a new name. PHP only reads a multipart body on POST: a change with a file is
     * a POST, a change without one may be a PATCH with a JSON body.
     */
    #[Route('/shows/{id}', name: 'api_quotas_show_update', methods: ['PATCH', 'POST'], requirements: ['id' => '\d+'])]
    public function update(Show $show, Request $request): JsonResponse
    {
        $payload = $request->getPayload();

        if ($payload->has('name')) {
            $name = trim((string) $payload->get('name'));
            if ('' === $name || mb_strlen($name) > 255) {
                return $this->error('"name" cannot be empty (255 characters at most).', 422);
            }
            $same = $this->shows->findOneBy(['name' => $name]);
            if (null !== $same && $same->getId() !== $show->getId()) {
                return $this->error('A show is already called "'.$name.'".', 409);
            }
        }
        if ($payload->has('punchline') && null !== ($punchline = $this->optionalText($payload->get('punchline'))) && mb_strlen($punchline) > 255) {
            return $this->error('"punchline" is 255 characters at most.', 422);
        }
        $file = $request->files->get('poster');
        if (null !== $file && !$file instanceof UploadedFile) {
            return $this->error('"poster" must be an image file.', 422);
        }
        if ($file instanceof UploadedFile && null !== ($problem = $this->imageProblem($file))) {
            return $this->error($problem, 422);
        }

        $slug = $show->getSlug();
        if (isset($name)) {
            $show->setName($name);
        }
        if ($payload->has('punchline')) {
            $show->setPunchline($this->optionalText($payload->get('punchline')));
        }
        if ($payload->has('description')) {
            $show->setDescription($this->optionalText($payload->get('description')));
        }
        if ($file instanceof UploadedFile) {
            $show->setPoster($this->mediaFrom($file));
        }
        if (null !== $slug) {
            $show->setSlug($slug);
        }
        $this->em->flush();

        return $this->json($this->present($show, $request, true));
    }

    /** Body (multipart/form-data): file. The picture is added at the end of the gallery of the show. */
    #[Route('/shows/{id}/pictures', name: 'api_quotas_show_picture', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function addPicture(Show $show, Request $request): JsonResponse
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return $this->error('"file" (an image file) is required.', 422);
        }
        if (null !== ($problem = $this->imageProblem($file))) {
            return $this->error($problem, 422);
        }

        $gallery = $show->getGallery();
        if (null === $gallery) {
            $gallery = new MediaGallery();
            $gallery->setName('Galerie '.$show->getName());
            $gallery->setContext(self::CONTEXT);
            $gallery->setDefaultFormat('default_small');
            $gallery->setEnabled(true);
            $show->setGallery($gallery);
        }

        $media = $this->mediaFrom($file);
        $item = new MediaGalleryItem();
        $item->setMedia($media);
        $item->setPosition($gallery->getGalleryItems()->count() + 1);
        $item->setEnabled(true);
        $gallery->addGalleryItem($item);
        $this->em->persist($gallery);
        $this->em->flush();

        return $this->json(['url' => $this->urlOf($media, $request), 'count' => $gallery->getGalleryItems()->count()], 201);
    }

    /** Query: q (part of a name or an e-mail address). The users a show can be given to: artists and administrators. */
    #[Route('/owners', name: 'api_quotas_owners', methods: ['GET'])]
    public function owners(Request $request): JsonResponse
    {
        $qb = $this->users->createQueryBuilder('u')
            ->andWhere('u.roles LIKE :artist OR u.roles LIKE :admin')
            ->setParameter('artist', '%"ROLE_ARTIST"%')
            ->setParameter('admin', '%ADMIN"%')
            ->orderBy('u.lastname', 'ASC')->addOrderBy('u.firstname', 'ASC')
            ->setMaxResults(self::MAX_PAGE_SIZE);
        $term = trim((string) $request->query->get('q', ''));
        if ('' !== $term) {
            $qb->andWhere('u.firstname LIKE :term OR u.lastname LIKE :term OR u.email LIKE :term')->setParameter('term', '%'.addcslashes($term, '%_\\').'%');
        }

        return $this->json(['owners' => array_map(fn (User $user): array => $this->presentOwner($user), $qb->getQuery()->getResult())]);
    }

    /** @return array<string, mixed> */
    private function present(Show $show, Request $request, bool $full): array
    {
        $presented = [
            'id' => $show->getId(),
            'name' => $show->getName(),
            'slug' => $show->getSlug(),
            'url' => $this->generateUrl('app_show_details', ['slug' => $show->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL),
            'punchline' => $show->getPunchline(),
            'poster' => null === $show->getPoster() ? null : $this->urlOf($show->getPoster(), $request),
            'owner' => null === $show->getOwner() ? null : $this->presentOwner($show->getOwner()),
        ];
        if ($full) {
            $presented['description'] = $show->getDescription();
            $presented['pictures'] = [];
            foreach ($show->getGallery()?->getGalleryItems() ?? [] as $item) {
                if (null !== $item->getMedia() && self::PROVIDER === $item->getMedia()->getProviderName()) {
                    $presented['pictures'][] = $this->urlOf($item->getMedia(), $request);
                }
            }
        }

        return $presented;
    }

    /** @return array{id: int|null, label: string} */
    private function presentOwner(User $user): array
    {
        return ['id' => $user->getId(), 'label' => sprintf('%s (%s)', trim($user->getFirstname().' '.$user->getLastname()), $user->getEmail())];
    }

    /** The original file of a media, as an absolute address. */
    private function urlOf(MediaInterface $media, Request $request): string
    {
        $provider = $this->pool->getProvider($media->getProviderName());
        $url = $provider->generatePublicUrl($media, MediaProviderInterface::FORMAT_REFERENCE);

        return 1 === preg_match('#^https?://#i', $url) ? $url : $request->getSchemeAndHttpHost().$url;
    }

    private function mediaFrom(UploadedFile $file): MediaInterface
    {
        $media = $this->mediaManager->create();
        $media->setContext(self::CONTEXT);
        $media->setProviderName(self::PROVIDER);
        $media->setBinaryContent($file);
        $this->mediaManager->save($media);

        return $media;
    }

    /** Why a file is not accepted, or null: it must be a JPEG, a PNG, a WebP or a GIF of 10 MB at most. */
    private function imageProblem(UploadedFile $file): ?string
    {
        if (!$file->isValid()) {
            return 'The file could not be received: '.$file->getErrorMessage();
        }
        if ($file->getSize() > self::MAX_IMAGE_BYTES) {
            return 'The image is over 10 MB.';
        }
        $type = (new \finfo(\FILEINFO_MIME_TYPE))->file($file->getPathname());
        if (!in_array($type, self::IMAGE_TYPES, true) || false === @getimagesize($file->getPathname())) {
            return 'Only JPEG, PNG, WebP or GIF images are accepted.';
        }

        return null;
    }

    private function optionalText(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);

        return '' === $text ? null : $text;
    }

    private function error(string $message, int $status): JsonResponse
    {
        return $this->json(['error' => $message], $status);
    }
}
