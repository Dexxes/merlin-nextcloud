<?php

declare(strict_types=1);

namespace Merlin\Standalone\Controller;

use Merlin\Core\Api\ApiRequest;
use Merlin\Core\Api\ContentFilterApi;
use Merlin\Core\Api\ReportApi;
use Merlin\Core\Api\RetentionApi;
use Merlin\Core\Port\UserSettings;
use Merlin\Standalone\Auth\RegistrationService;
use Merlin\Standalone\Auth\SessionService;
use Merlin\Standalone\Cron\DailyJobs;
use Merlin\Standalone\Db\UserRepository;
use Merlin\Standalone\Http\Request;
use Merlin\Standalone\Http\Response;
use Merlin\Standalone\I18n\AppTranslations;
use Merlin\Standalone\I18n\Translator;
use Merlin\Standalone\Version;

/**
 * Die Vue-App im Standalone-Server (Plan „gemeinsames Repo“, Etappe 5):
 * der Reader unter GET / und die öffentliche Share-Ansicht unter
 * GET /s/{token}, die Gegenstücke zu Nextclouds page#index und
 * public_share#show. Beide Seiten sind nur eine Hülle; das Frontend
 * (npm run build:standalone, Ausgabe public/app/) holt alles Weitere über
 * die gemeinsame API. Dazu Konto und Verwaltung als Ansichten der App und
 * GET /settings (persönliche Content-Filter, wie Settings\PersonalSettings
 * in Nextcloud).
 * Startwerte, die in Nextcloud IInitialState liefert,
 * stehen hier als JSON in <script id="merlin-state">
 * (frontend/src/platform/standalone.js).
 */
final class AppController {
	public const BUILD_DIR = __DIR__ . '/../../public/app';

	public function __construct(
		private readonly SessionService $sessions,
		private readonly UserSettings $userSettings,
		private readonly UserRepository $users,
		private readonly ContentFilterApi $contentFilters,
		private readonly RetentionApi $retention,
		private readonly ReportApi $report,
		private readonly DailyJobs $dailyJobs,
		private readonly RegistrationService $registration,
	) {
	}

	public function reader(Request $request): Response {
		$user = $this->currentUser();
		if ($user === null) {
			return Response::redirect('/login');
		}
		// Ohne System-Cron: Löschfrist hier nachholen (siehe DailyJobs).
		$this->dailyJobs->scheduleFromWebRequest();
		return $this->app($request, $user);
	}

	/** Die App, geöffnet in der Ansicht „Konto“ (Profil und API-Tokens). */
	public function account(Request $request): Response {
		$user = $this->currentUser();
		if ($user === null) {
			return Response::redirect('/login?return=' . rawurlencode('/account'));
		}
		return $this->app($request, $user, ['initialView' => 'account']);
	}

	/**
	 * @param array<string, mixed> $user
	 * @param array<string, mixed> $values zusätzliche Startwerte
	 */
	private function app(Request $request, array $user, array $values = []): Response {
		$basePath = rtrim(Response::getBasePath(), '/');
		return $this->render($request, 'main', ['merlin-app'], $values + [
			'account' => [
				'username' => $user['username'],
				'email' => $user['email'],
				'isAdmin' => $user['role'] === 'admin',
				'userAdminUrl' => $user['role'] === 'admin' ? $basePath . '/admin' : null,
				'logoutUrl' => $basePath . PageController::logoutUrl($this->sessions),
			],
			'appInfo' => Version::appInfo(),
			// PWA wie in Nextclouds PageController (Manifest-Link im Template)
			'swUrl' => $basePath . '/sw.js',
		], $user);
	}

	/** Kein Login nötig: der Token ist die einzige Berechtigung (wie in Nextcloud). */
	public function publicShare(Request $request): Response {
		return $this->render($request, 'public', ['merlin-public-app'], [
			'shareToken' => (string) $request->routeParam('token'),
		], null);
	}

	/** Persönliche Content-Filter (Startwert wie Settings\PersonalSettings). */
	public function personalSettings(Request $request): Response {
		$user = $this->currentUser();
		if ($user === null) {
			return Response::redirect('/login?return=' . rawurlencode('/settings'));
		}
		$isAdmin = $user['role'] === 'admin';
		$data = $this->contentFilters->userIndex($this->apiRequest($user))->data;
		return $this->render($request, 'personal', ['merlin-personal-settings'], [
			'userContentFilters' => $data + [
				'isAdmin' => $isAdmin,
				'adminSettingsUrl' => $isAdmin ? rtrim(Response::getBasePath(), '/') . '/settings/admin' : null,
			],
		], $user, 'app.personalSettings');
	}

	/**
	 * Verwaltung (Benutzer, Löschfrist, Content-Filter), nur für Admins:
	 * GET /settings/admin und GET /admin, als Ansicht der App. Die Startwerte
	 * kommen nur hier mit, deshalb lädt der Verwaltungs-Link die Seite neu.
	 */
	public function adminSettings(Request $request): Response {
		$user = $this->currentUser();
		if ($user === null) {
			return Response::redirect('/login?return=' . rawurlencode('/settings/admin'));
		}
		if ($user['role'] !== 'admin') {
			return Response::redirect('/settings');
		}
		$apiRequest = $this->apiRequest($user);
		return $this->app($request, $user, [
			'initialView' => 'admin',
			'admin' => [
				'userId' => (int) $user['id'],
				'mailAvailable' => $this->registration->mailAvailable(),
				'inviteRequired' => $this->registration->requiresInvite(),
			],
			'retentionAdmin' => $this->retention->adminShow($apiRequest)->data,
			'reportAdmin' => $this->report->adminShow($apiRequest)->data,
			'contentFilters' => $this->contentFilters->index($apiRequest)->data,
		]);
	}

	/** @return array<string, mixed>|null aktive users-Zeile der Session */
	private function currentUser(): ?array {
		$userId = $this->sessions->currentUserId();
		$user = $userId === null ? null : $this->users->findById($userId);
		return $user !== null && (bool) $user['is_active'] ? $user : null;
	}

	private function apiRequest(array $user): ApiRequest {
		return new ApiRequest((string) $user['id'], [], static fn (): string => '', [], '');
	}

	/**
	 * Konto-Links für die Seitenleiste der App (platform accountLinks()).
	 *
	 * @return list<array{id: string, href: string}>
	 */
	private static function links(string $basePath, array $user, string $logoutPath): array {
		$links = [
			['id' => 'account', 'href' => $basePath . '/account'],
			['id' => 'contentFilters', 'href' => $basePath . '/settings'],
		];
		if ($user['role'] === 'admin') {
			$links[] = ['id' => 'admin', 'href' => $basePath . '/settings/admin'];
		}
		$links[] = ['id' => 'logout', 'href' => $basePath . $logoutPath];
		return $links;
	}

	/**
	 * @param string $entry Name des Vite-Einstiegs (merlin-{entry}.mjs/.css)
	 * @param list<string> $mountIds Container, in die der Einstieg seine App(s) setzt
	 * @param array<string, mixed> $values Startwerte für loadState()
	 * @param array<string, mixed>|null $user angemeldeter Nutzer (null: öffentliche Seite)
	 * @param string|null $pageTitle Übersetzungs-Key: Seite mit Navigationsleiste (Einstellungen)
	 */
	private function render(Request $request, string $entry, array $mountIds, array $values, ?array $user, ?string $pageTitle = null): Response {
		$basePath = rtrim(Response::getBasePath(), '/');
		$t = Translator::forRequest($request, $this->sessions, $this->userSettings, $user === null ? null : (string) $user['id']);
		$state = [
			'base' => $basePath,
			'loginUrl' => $user === null ? null : $basePath . '/login',
			'links' => $user === null ? [] : self::links($basePath, $user, PageController::logoutUrl($this->sessions)),
			'l10n' => AppTranslations::load($t->locale()),
			'values' => $values,
		];
		$built = is_file(self::BUILD_DIR . '/js/merlin-' . $entry . '.mjs');
		$vars = [
			't' => $t,
			'basePath' => $basePath,
			'logoutUrl' => $basePath . PageController::logoutUrl($this->sessions),
			'entry' => $entry,
			'mountIds' => $mountIds,
			'pageTitle' => $pageTitle,
			'pwa' => $entry === 'main',
			'isAdmin' => $user !== null && $user['role'] === 'admin',
			'built' => $built,
			// JSON im <script>: "</script>" und "<!--" dürfen nicht entstehen.
			'stateJson' => json_encode($state, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
		];
		extract($vars);
		ob_start();
		include __DIR__ . '/../../templates/app.php';
		return Response::html((string) ob_get_clean(), $built ? 200 : 503, [
			// Artikelbilder und -videos kommen von beliebigen Domains (wie
			// PageController/PublicShareController in Nextcloud).
			'Content-Security-Policy' => "default-src 'self'; img-src * data: blob:; media-src * data: blob:; "
				. "style-src 'self' 'unsafe-inline'; font-src 'self' data:; "
				// hls.js lädt HLS per fetch: dieselben Sender-CDNs wie in Nextcloud
				// (AddContentSecurityPolicyListener).
				. "connect-src 'self' https://*.ard-mcdn.de https://*.akamaized.net https://*.akamaihd.net "
				. 'https://*.swr.de https://*.ndr.de https://*.wdr.de https://*.br.de https://*.hr.de https://*.mdr.de '
				. 'https://*.rbb-online.de https://*.sr.de https://*.radiobremen.de https://*.daserste.de https://*.dw.com; '
				. "worker-src 'self' blob:; frame-src 'none'; object-src 'none'; base-uri 'self'; frame-ancestors 'self'",
			'Referrer-Policy' => 'no-referrer',
		]);
	}
}
