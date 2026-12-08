<?php

namespace App\Configuration\Application\Service;

use App\Configuration\Domain\Entity\HistoriqueSetting;
use App\Configuration\Domain\Entity\Setting;
use App\Configuration\Domain\Enum\TypeValeur;
use App\Configuration\Domain\Repository\HistoriqueSettingRepositoryInterface;
use App\Configuration\Domain\Repository\SettingRepositoryInterface;
use App\IdentityAccess\Domain\Entity\Utilisateur;
use App\Impression\Application\Service\StampDigitizer;
use App\SharedKernel\Application\Event\DomainEventDispatcherInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class AgenceCachetUploadService
{
    public const SETTING_KEY = 'AGENCE_CACHET_URL';
    public const PUBLIC_PATH_PREFIX = '/uploads/seals/';
    public const DEFAULT_PUBLIC_PATH = '/uploads/seals/cachet-signature.png';
    public const BUNDLED_RELATIVE_PATH = 'assets/impression/cachet-signature.png';
    private const RELATIVE_DIR = 'public/uploads/seals';
    private const UPLOAD_FILENAME = 'agence-cachet.png';
    private const MAX_SIZE = '2M';

    /** @var list<string> */
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
    ];

    public function __construct(
        private readonly SettingRepositoryInterface $settingRepository,
        private readonly HistoriqueSettingRepositoryInterface $historiqueSettingRepository,
        private readonly DomainEventDispatcherInterface $eventDispatcher,
        private readonly ValidatorInterface $validator,
        private readonly StampDigitizer $digitizer,
        private readonly string $projectDir,
    ) {
    }

    public function upload(UploadedFile $file, Utilisateur $utilisateur): Setting
    {
        $this->assertValidImage($file);
        $binary = file_get_contents($file->getPathname());
        if (!is_string($binary) || $binary === '') {
            throw new \InvalidArgumentException('Fichier invalide ou upload incomplet.');
        }

        $png = $this->digitizer->digitize($binary);
        $directory = $this->directory();
        $this->removeUploadedFile($directory);
        if (file_put_contents($directory.\DIRECTORY_SEPARATOR.self::UPLOAD_FILENAME, $png) === false) {
            throw new \RuntimeException('Impossible d’enregistrer le cachet numérisé.');
        }

        return $this->persistSettingValue(self::PUBLIC_PATH_PREFIX.self::UPLOAD_FILENAME.'?v='.time(), $utilisateur, 'Upload signature et cachet');
    }

    public function clear(Utilisateur $utilisateur): Setting
    {
        $directory = $this->projectDir.\DIRECTORY_SEPARATOR.str_replace('/', \DIRECTORY_SEPARATOR, self::RELATIVE_DIR);
        if (is_dir($directory)) {
            $this->removeUploadedFile($directory);
        }

        return $this->persistSettingValue('', $utilisateur, 'Suppression signature et cachet');
    }

    public function restore(Utilisateur $utilisateur): Setting
    {
        return $this->persistSettingValue(self::DEFAULT_PUBLIC_PATH, $utilisateur, 'Restauration du cachet numérisé');
    }

    public function resolveForDocuments(?string $value): ?string
    {
        $value = trim((string) $value);
        if (preg_match('#\Adata:image/(png|jpeg|gif|webp);base64,#', $value) === 1) {
            return $value;
        }

        if ($value !== '' && $value !== 'none' && $value !== 'builtin' && $value !== self::DEFAULT_PUBLIC_PATH) {
            $custom = $this->embedPublicPath($value);
            if ($custom !== null) {
                return $custom;
            }
        }

        return $this->embedAbsolute($this->projectDir.\DIRECTORY_SEPARATOR.str_replace('/', \DIRECTORY_SEPARATOR, self::BUNDLED_RELATIVE_PATH));
    }

    private function embedPublicPath(string $value): ?string
    {
        $path = parse_url($value, PHP_URL_PATH) ?: '';
        if (!str_starts_with($path, self::PUBLIC_PATH_PREFIX) || str_contains($path, '..')) {
            return null;
        }

        $relative = ltrim($path, '/');
        $absolute = $this->projectDir.\DIRECTORY_SEPARATOR.'public'.\DIRECTORY_SEPARATOR.str_replace('/', \DIRECTORY_SEPARATOR, $relative);

        return $this->embedAbsolute($absolute);
    }

    private function embedAbsolute(string $absolute): ?string
    {
        if (!is_file($absolute)) {
            return null;
        }
        $binary = file_get_contents($absolute);
        if (!is_string($binary) || $binary === '') {
            return null;
        }
        $mime = mime_content_type($absolute) ?: '';
        if (!str_starts_with($mime, 'image/')) {
            $mime = match (strtolower(pathinfo($absolute, PATHINFO_EXTENSION))) {
                'png' => 'image/png',
                'jpg', 'jpeg' => 'image/jpeg',
                'gif' => 'image/gif',
                'webp' => 'image/webp',
                default => '',
            };
        }
        if ($mime === '') {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($binary);
    }

    private function directory(): string
    {
        $directory = $this->projectDir.\DIRECTORY_SEPARATOR.str_replace('/', \DIRECTORY_SEPARATOR, self::RELATIVE_DIR);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException('Impossible de créer le dossier de stockage du cachet.');
        }

        return $directory;
    }

    private function assertValidImage(UploadedFile $file): void
    {
        if (!$file->isValid()) {
            throw new \InvalidArgumentException('Fichier invalide ou upload incomplet.');
        }

        $violations = $this->validator->validate($file, [
            new Assert\NotBlank(message: 'Aucun fichier reçu.'),
            new Assert\Image(
                maxSize: self::MAX_SIZE,
                mimeTypes: self::ALLOWED_MIME_TYPES,
                mimeTypesMessage: 'Seules les images JPEG, PNG, WebP et GIF sont acceptées.',
                maxSizeMessage: 'Le cachet ne doit pas dépasser {{ limit }} {{ suffix }}.',
            ),
        ]);

        if (\count($violations) > 0) {
            throw new \InvalidArgumentException((string) $violations->get(0)->getMessage());
        }
    }

    private function persistSettingValue(string $valeur, Utilisateur $utilisateur, string $motif): Setting
    {
        $setting = $this->settingRepository->findByCle(self::SETTING_KEY);
        if (null === $setting) {
            $setting = new Setting(
                self::SETTING_KEY,
                self::DEFAULT_PUBLIC_PATH,
                TypeValeur::STRING,
                'Signature et cachet numérisés, posés dans l’espace signature',
            );
            $this->settingRepository->save($setting);
        }

        $ancienneValeur = $setting->getValeur();
        $setting->modifier($valeur, $utilisateur->getId(), $motif);
        $this->historiqueSettingRepository->save(new HistoriqueSetting(
            $setting->getCle(),
            $ancienneValeur,
            $valeur,
            $utilisateur->getId(),
            $motif,
        ), false);
        $this->settingRepository->save($setting, false);

        foreach ($setting->pullDomainEvents() as $event) {
            $this->eventDispatcher->dispatch($event);
        }

        $this->settingRepository->save($setting);

        return $setting;
    }

    private function removeUploadedFile(string $directory): void
    {
        $path = $directory.\DIRECTORY_SEPARATOR.self::UPLOAD_FILENAME;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
