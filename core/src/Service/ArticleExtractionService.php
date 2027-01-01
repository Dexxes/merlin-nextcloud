<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

use Merlin\Core\Domain\Article;
use Merlin\Core\Extraction\ContentExtractorService;
use Merlin\Core\Extraction\Login\PaywallLoginRequiredException;
use Merlin\Core\Extraction\UnsupportedSiteException;
use Merlin\Core\Port\ArticleStore;
use Merlin\Core\Port\Scheduler;

/**
 * Inhalt eines gespeicherten Artikels nach der Antwort holen (POST
 * /api/articles und „Erneut versuchen“). Am Ende ist is_processing immer 0:
 * mit Inhalt, mit requiresLoginDomain (Paywall ohne gültige Zugangsdaten),
 * mit unsupportedSiteDomain ($unsupported.xml) oder ohne Inhalt bei einem
 * Fehler.
 */
final class ArticleExtractionService {
	public function __construct(
		private ContentExtractorService $extractor,
		private ArticleStore $articles,
		private Scheduler $scheduler,
	) {
	}

	/**
	 * @param string|null $html HTML der Seite, falls der Client es mitschickt
	 *        (Browser-Erweiterung: kein zweiter Abruf, geht auch hinter
	 *        Paywalls und bei per JavaScript gebauten Seiten)
	 * @param string|null $title,$author vom Client vorgegeben (z. B. Betreff
	 *        und Absender einer Mail), gewinnen gegen die Extraktion
	 * @param bool $keepImported nach einem Import: Adresse behalten, Auszug nur
	 *        ersetzen, wenn die Seite einen hat
	 */
	public function schedule(int $articleId, string $url, string $userId, ?string $html = null, ?string $title = null, ?string $author = null, bool $keepImported = false): void {
		$this->scheduler->afterResponse(fn () => $this->run($articleId, $url, $userId, $html, $title, $author, $keepImported));
	}

	public function run(int $articleId, string $url, string $userId, ?string $html = null, ?string $title = null, ?string $author = null, bool $keepImported = false): void {
		try {
			$extracted = $html !== null && $html !== ''
				? $this->extractor->extractFromHtml($url, $html, $userId)
				: $this->extractor->extract($url, null, $userId);
			if ($title !== null && $title !== '') {
				$extracted['title'] = $title;
			}
			if ($author !== null && $author !== '') {
				$extracted['author'] = $author;
				// Der erkannte Profil-Link gehört zum erkannten, nicht zum
				// mitgegebenen Autor.
				$extracted['authorUrl'] = null;
				$extracted['authors'] = null;
			}
			$article = $this->articles->find($articleId, $userId);
			if ($article === null) {
				return; // inzwischen gelöscht
			}
			// Importierter Eintrag: die Adresse aus der Datei bleibt, sonst legte ein
			// erneuter Import ihn doppelt an.
			$article->setUrl($keepImported ? $url : ($extracted['url'] ?? $url));
			$article->setTitle((string) $extracted['title']);
			$article->setContent((string) $extracted['content']);
			if (!$keepImported || !empty($extracted['excerpt'])) {
				$article->setExcerpt($extracted['excerpt']);
			}
			$article->setAuthor($extracted['author']);
			$article->setAuthorUrl($extracted['authorUrl'] ?? null);
			$article->setAuthors(Article::encodeAuthors($extracted['authors'] ?? null));
			$article->setSiteName($extracted['siteName']);
			$article->setImageUrl($extracted['imageUrl']);
			$article->setReadingTime((int) $extracted['readingTime']);
			if (!empty($extracted['publishedAt'])) {
				$article->setPublishedAt($extracted['publishedAt']);
			}
			if (!empty($extracted['category'])) {
				$article->setCategory($extracted['category']);
			}
			$article->setIsPaywalled(!empty($extracted['isPaywalled']) ? 1 : 0);
			$article->setPaywallSubscribeUrl($extracted['paywallSubscribeUrl'] ?? null);
			// Ein erneuter Versuch darf ein vorhandenes Seiten-Icon nicht löschen.
			if (!empty($extracted['siteIconUrl'])) {
				$article->setSiteIconUrl($extracted['siteIconUrl']);
			}
			$article->setSiteSubscribeUrl($extracted['siteSubscribeUrl'] ?? null);
			$article->setUpdatedAt(new \DateTime());
			$article->setIsProcessing(0);
			$this->articles->update($article);
		} catch (PaywallLoginRequiredException $e) {
			// Kein Fehlschlag: der Client bietet einen Login-Dialog an.
			$this->finish($articleId, $userId, static function (Article $a) use ($e): void {
				$a->setRequiresLoginDomain($e->domain);
				$a->setRequiresLoginPage($e->loginPage);
				self::applyPreview($a, $e->preview);
			});
		} catch (UnsupportedSiteException $e) {
			// Domain steht in $unsupported.xml: Hinweis statt „Erneut versuchen“.
			$this->finish($articleId, $userId, static function (Article $a) use ($e): void {
				$a->setUnsupportedSiteDomain($e->domain);
			});
		} catch (\Throwable) {
			// Fehlgeschlagen (der Extraktor protokolliert selbst): Spinner beenden.
			$this->finish($articleId, $userId, static function (): void {
			});
		}
	}

	/** Was die öffentliche Seite hergibt; leere Werte überschreiben nichts. */
	private static function applyPreview(Article $a, array $preview): void {
		$setters = [
			'url' => 'setUrl', 'title' => 'setTitle', 'excerpt' => 'setExcerpt',
			'author' => 'setAuthor', 'authorUrl' => 'setAuthorUrl', 'siteName' => 'setSiteName',
			'imageUrl' => 'setImageUrl', 'siteIconUrl' => 'setSiteIconUrl',
			'siteSubscribeUrl' => 'setSiteSubscribeUrl', 'publishedAt' => 'setPublishedAt',
		];
		foreach ($setters as $key => $setter) {
			if (!empty($preview[$key])) {
				$a->$setter($preview[$key]);
			}
		}
		if (!empty($preview['authors'])) {
			$a->setAuthors(Article::encodeAuthors($preview['authors']));
		}
	}

	private function finish(int $articleId, string $userId, callable $apply): void {
		try {
			$article = $this->articles->find($articleId, $userId);
			if ($article === null) {
				return;
			}
			$article->setIsProcessing(0);
			$apply($article);
			$this->articles->update($article);
		} catch (\Throwable) {
			// Nichts mehr zu tun.
		}
	}
}
