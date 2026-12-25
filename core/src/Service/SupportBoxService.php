<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

use Merlin\Core\Domain\ArticleSnapshot;
use Merlin\Core\Port\ContentFilterSource;
use Merlin\Core\Port\SiteSessions;
use Merlin\Core\Port\UserSettings;

/**
 * Daten für die Support-Infobox ("Dir gefällt der Artikel von …? Überlege ein
 * Abo abzuschließen oder zu spenden"), die die Clients beim Rendern zwischen
 * zwei Absätze setzen.
 *
 * Warum ein Datenfeld und kein HTML im gespeicherten Content: ein eingefügter
 * Absatz würde Highlight-XPaths verschieben, vom TTS mitgelesen, in Export und
 * Share-Link mitgeliefert und wäre nach dem späteren Hinterlegen von
 * Zugangsdaten nicht mehr entfernbar.
 *
 * Quellen in der (gemergten) Domain-Config:
 *   <paywall><subscribe url="…"/></paywall>   – Abo-Seite
 *   <metadata><donations url="…"/></metadata> – Spenden-Seite
 * Ohne Abo-Seite in der Config gilt die beim Extrahieren erkannte Abo-Seite
 * einer Plattform-Publikation (Substack, …, siehe $platforms.xml).
 */
class SupportBoxService {
	public const DEFAULT_ACCENT = '#FF3B30';

	public function __construct(
		private ContentFilterSource $filters,
		private SiteSessions $siteCredentials,
		private UserSettings $config,
	) {
	}

	/**
	 * Box für den eingeloggten Leser: entfällt, wenn er für die Seite einen
	 * aktiven Abo-Login hinterlegt hat.
	 *
	 * @return array{siteName:string,subscribeUrl:?string,donationsUrl:?string,accentColor:string,iconUrl:?string}|null
	 */
	public function forReader(ArticleSnapshot $article, string $userId): ?array {
		return $this->build($article, $userId, true);
	}

	/**
	 * Box für die öffentliche Share-Ansicht: immer, unabhängig vom Login des
	 * Erstellers; Akzentfarbe des Erstellers ($ownerUserId).
	 *
	 * @return array{siteName:string,subscribeUrl:?string,donationsUrl:?string,accentColor:string,iconUrl:?string}|null
	 */
	public function forShare(ArticleSnapshot $article, string $ownerUserId): ?array {
		return $this->build($article, $ownerUserId, false);
	}

	/**
	 * @return array{siteName:string,subscribeUrl:?string,donationsUrl:?string,accentColor:string,iconUrl:?string}|null
	 */
	private function build(ArticleSnapshot $article, string $userId, bool $hideWithLogin): ?array {
		$url    = (string) $article->getUrl();
		$domain = $this->filters->normalizeUrlDomain($url);
		if ($domain === '') {
			return null;
		}

		$config = $this->filters->getMerged($domain, $userId);
		$subscribeUrl = $this->firstUrl($config?->xpath('paywall/subscribe') ?: []);
		$donationsUrl = $this->firstUrl($config?->xpath('metadata/donations') ?: []);
		$detected     = (string) $article->getSiteSubscribeUrl();
		if ($subscribeUrl === null && $this->isHttpUrl($detected)) {
			$subscribeUrl = $detected;
		}
		if ($subscribeUrl === null && $donationsUrl === null) {
			return null;
		}

		if ($hideWithLogin && $this->siteCredentials->hasActiveLogin($userId, $domain)) {
			return null;
		}

		$siteName = trim((string) $article->getSiteName());

		return [
			'siteName'     => $siteName !== '' ? $siteName : $domain,
			'subscribeUrl' => $subscribeUrl,
			'donationsUrl' => $donationsUrl,
			'accentColor'  => $this->accentColor($userId),
			'iconUrl'      => $this->iconUrl($article),
		];
	}

	/**
	 * Erste gültige absolute http(s)-URL aus den url-Attributen. Der Validator
	 * prüft das schon beim Speichern; hier nochmal, weil die URL in ein
	 * href-Attribut der Clients wandert (kein javascript:/data:).
	 *
	 * @param iterable<\SimpleXMLElement> $rules
	 */
	private function firstUrl(iterable $rules): ?string {
		foreach ($rules as $rule) {
			$candidate = trim((string) ($rule['url'] ?? ''));
			if ($candidate === '') {
				continue;
			}
			$scheme = strtolower((string) parse_url($candidate, PHP_URL_SCHEME));
			if (($scheme === 'http' || $scheme === 'https') && filter_var($candidate, FILTER_VALIDATE_URL) !== false) {
				return $candidate;
			}
		}
		return null;
	}

	/**
	 * Icon der konkreten Artikelseite (beim Extrahieren gelesen, siehe
	 * ContentExtractorService::extractSiteIconUrl()). Bei Artikeln aus der Zeit
	 * vor der Spalte site_icon_url: /favicon.ico der Origin - ohne zusätzlichen
	 * Request beim Öffnen; ein nicht ladbares Bild blendet der Client aus (ein
	 * erneutes Extrahieren setzt das echte Icon).
	 */
	private function iconUrl(ArticleSnapshot $article): ?string {
		$stored = trim((string) $article->getSiteIconUrl());
		if ($stored !== '' && $this->isHttpUrl($stored)) {
			return $stored;
		}
		$parts  = parse_url((string) $article->getUrl());
		$scheme = strtolower($parts['scheme'] ?? '');
		$host   = $parts['host'] ?? '';
		if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
			return null;
		}
		return $scheme . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '') . '/favicon.ico';
	}

	private function isHttpUrl(string $candidate): bool {
		$scheme = strtolower((string) parse_url($candidate, PHP_URL_SCHEME));
		return ($scheme === 'http' || $scheme === 'https') && filter_var($candidate, FILTER_VALIDATE_URL) !== false;
	}

	/** Akzentfarbe des Nutzers (Reader-Einstellung), validiert als #RRGGBB. */
	public function accentColor(string $userId): string {
		$value = $this->config->get($userId, 'reader', 'accentColor', self::DEFAULT_ACCENT);
		return preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? $value : self::DEFAULT_ACCENT;
	}
}
