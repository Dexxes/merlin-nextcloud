<?php

declare(strict_types=1);

namespace Merlin\Standalone;

use Merlin\Core\Persistence\PdoConnection;
use Merlin\Core\Persistence\SqlArticleStore;
use Merlin\Core\Persistence\SqlCommentGuestStore;
use Merlin\Core\Persistence\SqlCommentStore;
use Merlin\Core\Persistence\SqlContentFilterStore;
use Merlin\Core\Persistence\SqlDatabase;
use Merlin\Core\Persistence\SqlHighlightStore;
use Merlin\Core\Persistence\SqlReminderStore;
use Merlin\Core\Persistence\SqlReportStore;
use Merlin\Core\Persistence\SqlRetentionStore;
use Merlin\Core\Persistence\SqlShareStore;
use Merlin\Core\Persistence\SqlSiteCredentialStore;
use Merlin\Core\Persistence\SqlSiteShareStore;
use Merlin\Core\Persistence\SqlStatsStore;
use Merlin\Core\Persistence\SqlTagStore;
use Merlin\Core\Port;
use Merlin\Core\Service\ArticleDeletionService;
use Merlin\Core\Service\FileEntries;
use Merlin\Core\Service\ShutdownScheduler;
use Merlin\Core\Service\SiteCredentialService;
use Merlin\Core\Service\TtsStreamService;
use Merlin\Standalone\Adapter\ConfigInstanceSecret;
use Merlin\Standalone\Adapter\GdFilePreviews;
use Merlin\Standalone\Adapter\LocalFileStorage;
use Merlin\Standalone\Adapter\LocalImportStaging;
use Merlin\Standalone\Adapter\LocalStoredFile;
use Merlin\Standalone\Adapter\PhpSession;
use Merlin\Standalone\Adapter\SodiumCrypto;
use Merlin\Standalone\Adapter\StandaloneAppSettings;
use Merlin\Standalone\Adapter\StandaloneContentFilterRepository;
use Merlin\Standalone\Adapter\SqlThrottler;
use Merlin\Standalone\Adapter\StandalonePlatform;
use Merlin\Standalone\Adapter\StandaloneTranslations;
use Merlin\Standalone\Adapter\StandaloneTranslator;
use Merlin\Standalone\Adapter\StandaloneUrlGenerator;
use Merlin\Standalone\Adapter\StandaloneUserDirectory;
use Merlin\Standalone\Adapter\StandaloneUserSettings;
use Merlin\Standalone\Auth\PasswordResetService;
use Merlin\Standalone\Cron\DailyJobs;
use Merlin\Standalone\Db\Sqlite;
use Merlin\Standalone\Mail\MailerInterface;
use Merlin\Standalone\Mail\MailerFactory;
use Merlin\Standalone\Logging\FileLogger;
use Psr\Log\LoggerInterface;

/**
 * Container des Servers: einmal je Request (public/index.php) oder
 * CLI-Aufruf (bin/merlin) gebaut. Ports des Kerns zeigen auf die Adapter in
 * PORTS; Klassen aus Merlin\Core\ und Merlin\Standalone\ baut get() per
 * Reflection aus ihren Konstruktor-Typen, wie das Autowiring in Nextcloud
 * (Application::autowire()). Jede Klasse entsteht höchstens einmal.
 */
final class App {
	/**
	 * Port => Implementierung (Wertobjekte stehen in VALUE_PORTS). tests/test-wiring.php
	 * prüft, dass jeder Port in core/src/Port/ in einer der beiden Listen steht.
	 *
	 * @var array<class-string, class-string>
	 */
	public const PORTS = [
		Port\AppSettings::class         => StandaloneAppSettings::class,
		Port\ArticleDeletion::class     => ArticleDeletionService::class,
		Port\ArticleFiles::class        => FileEntries::class,
		Port\ArticleStore::class        => SqlArticleStore::class,
		Port\CommentGuestStore::class   => SqlCommentGuestStore::class,
		Port\CommentStore::class        => SqlCommentStore::class,
		Port\Connection::class          => PdoConnection::class,
		Port\ContentFilterEditor::class => StandaloneContentFilterRepository::class,
		Port\ContentFilterSource::class => StandaloneContentFilterRepository::class,
		Port\ContentFilterStore::class  => SqlContentFilterStore::class,
		Port\Crypto::class              => SodiumCrypto::class,
		Port\Database::class            => SqlDatabase::class,
		Port\FilePreviews::class        => GdFilePreviews::class,
		Port\FileStorage::class         => LocalFileStorage::class,
		Port\HighlightStore::class      => SqlHighlightStore::class,
		Port\ImportStaging::class       => LocalImportStaging::class,
		Port\InstanceSecret::class      => ConfigInstanceSecret::class,
		Port\Platform::class            => StandalonePlatform::class,
		Port\ReminderStore::class       => SqlReminderStore::class,
		Port\ReportStore::class         => SqlReportStore::class,
		Port\RetentionStore::class      => SqlRetentionStore::class,
		Port\Scheduler::class           => ShutdownScheduler::class,
		Port\Session::class             => PhpSession::class,
		Port\ShareStore::class          => SqlShareStore::class,
		Port\SiteCredentialStore::class => SqlSiteCredentialStore::class,
		Port\SiteSessions::class        => SiteCredentialService::class,
		Port\SiteShareStore::class      => SqlSiteShareStore::class,
		Port\StatsStore::class          => SqlStatsStore::class,
		Port\TagStore::class            => SqlTagStore::class,
		Port\Throttler::class           => SqlThrottler::class,
		Port\Translations::class        => StandaloneTranslations::class,
		Port\Translator::class          => StandaloneTranslator::class,
		Port\UrlGenerator::class        => StandaloneUrlGenerator::class,
		Port\UserDirectory::class       => StandaloneUserDirectory::class,
		Port\UserSettings::class        => StandaloneUserSettings::class,
		LoggerInterface::class          => FileLogger::class,
	];

	/**
	 * Ports, die nicht über den Container entstehen: StoredFile ist ein
	 * Wertobjekt, das LocalFileStorage als LocalStoredFile liefert.
	 */
	public const VALUE_PORTS = [
		Port\StoredFile::class => LocalStoredFile::class,
	];

	/** @var array<class-string, object> */
	private array $instances = [];

	/**
	 * @param array<class-string, object> $instances vorgegebene Instanzen, z. B.
	 *        In-Memory-Stores in Testharnesses
	 */
	public function __construct(private Config $config, array $instances = []) {
		$this->instances = $instances;
	}

	public static function fromConfigFile(?string $file = null): self {
		return new self(Config::load($file));
	}

	public function config(): Config {
		return $this->config;
	}

	public function connection(): PdoConnection {
		return $this->get(PdoConnection::class);
	}

	/**
	 * @template T of object
	 * @param class-string<T> $class
	 * @return T
	 */
	public function get(string $class): object {
		if (isset($this->instances[$class])) {
			return $this->instances[$class];
		}
		if (isset(self::VALUE_PORTS[$class])) {
			throw new \LogicException("{$class} entsteht nicht im Container (" . self::VALUE_PORTS[$class] . ').');
		}
		$implementation = self::PORTS[$class] ?? $class;
		$object = $this->instances[$implementation] ?? $this->build($implementation);
		return $this->instances[$class] = $this->instances[$implementation] = $object;
	}

	private function build(string $class): object {
		$root = dirname(__DIR__);
		return match ($class) {
			PdoConnection::class => Sqlite::open($this->config->string('db_path', $root . '/data/merlin.sqlite')),
			FileLogger::class => new FileLogger($this->config->string('log_path', $root . '/data/merlin.log'),
				$this->config->string('log_level', 'info')),
			ConfigInstanceSecret::class => new ConfigInstanceSecret($this->config->string('secret')),
			LocalFileStorage::class => new LocalFileStorage($this->connection(),
				$this->config->string('files_path', dirname($this->config->string('db_path', $root . '/data/merlin.sqlite')) . '/files')),
			// Neben der Datenbank, nicht im Webroot.
			LocalImportStaging::class => new LocalImportStaging(
				dirname($this->config->string('db_path', $root . '/data/merlin.sqlite')) . '/imports'),
			TtsStreamService::class => new TtsStreamService(
				rtrim($this->config->string('tts_url', 'http://127.0.0.1:5051'), '/')),
			StandaloneUrlGenerator::class => new StandaloneUrlGenerator($this->config->string('base_url', 'http://localhost')),
			\PDO::class => $this->connection()->pdo(),
			MailerInterface::class => MailerFactory::create($this->config->section('mail')),
			DailyJobs::class => $this->autowire($class, [
				'mode' => $this->config->string('background_jobs', 'web'),
			]),
			\Merlin\Standalone\Controller\DavController::class => $this->autowire($class, [
				'quota' => \Merlin\Standalone\Controller\DavController::parseSize($this->config->get('user_quota')),
			]),
			\Merlin\Standalone\Auth\RegistrationService::class => $this->autowire($class, [
				'baseUrl' => $this->config->string('base_url'),
				'invitePasswords' => $this->config->stringList('invite_passwords'),
			]),
			\Merlin\Standalone\Auth\SessionService::class => $this->autowire($class, [
				'trustedProxies' => $this->config->stringList('trusted_proxies'),
				'idleTimeout' => $this->config->int('session_idle_timeout', \Merlin\Standalone\Auth\SessionService::DEFAULT_IDLE_TIMEOUT),
			]),
			PasswordResetService::class => $this->autowire($class, [
				'baseUrl' => $this->config->string('base_url'),
				'ttlSeconds' => $this->config->int('password_reset_ttl', 3600),
			]),
			default => $this->autowire($class),
		};
	}

	/** @param array<string, mixed> $scalars Werte für Parameter ohne Klassentyp, nach Name */
	private function autowire(string $class, array $scalars = []): object {
		if (!str_starts_with($class, 'Merlin\\Core\\') && !str_starts_with($class, 'Merlin\\Standalone\\')) {
			throw new \LogicException("Kein Adapter für {$class}");
		}
		$reflection = new \ReflectionClass($class);
		if (!$reflection->isInstantiable()) {
			throw new \LogicException("Kein Adapter für {$class} (Schnittstelle oder abstrakt, fehlt in App::PORTS?)");
		}
		$args = [];
		foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
			$type = $parameter->getType();
			if (array_key_exists($parameter->getName(), $scalars)) {
				$args[] = $scalars[$parameter->getName()];
			} elseif ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
				$args[] = $this->get($type->getName());
			} elseif ($parameter->isDefaultValueAvailable()) {
				$args[] = $parameter->getDefaultValue();
			} else {
				throw new \LogicException("Kann {$class}::\${$parameter->getName()} nicht auflösen");
			}
		}
		return $reflection->newInstanceArgs($args);
	}
}
