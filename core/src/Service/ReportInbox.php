<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

use Psr\Log\LoggerInterface;

/**
 * Der Briefkasten der Merlin-Entwickler: eine Merlin-Instanz mit fester
 * Adresse, die Meldungen anderer Instanzen annimmt. Gesendet werden nur
 * Adresse und Kommentar, ohne Konto und ohne Token.
 */
class ReportInbox {
	public const URL = 'https://merlin.dexxes.de/api/reports/inbox';
	private const TIMEOUT_SECONDS = 8;

	public function __construct(private LoggerInterface $logger) {
	}

	/** Ob der Briefkasten die Meldung angenommen hat. */
	public function send(string $url, string $comment): bool {
		$code = $this->post((string) json_encode(['url' => $url, 'comment' => $comment], JSON_INVALID_UTF8_SUBSTITUTE));
		if ($code === 200) {
			return true;
		}
		$this->logger->warning('Meldung nicht weitergeleitet, HTTP ' . $code, ['app' => 'merlin']);
		return false;
	}

	/** @return int HTTP-Status, 0 ohne Antwort */
	protected function post(string $json): int {
		$ch = curl_init(self::URL);
		curl_setopt_array($ch, [
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => $json,
			CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
			CURLOPT_TIMEOUT        => self::TIMEOUT_SECONDS,
			CURLOPT_CONNECTTIMEOUT => self::TIMEOUT_SECONDS,
			CURLOPT_USERAGENT      => 'Merlin',
		]);
		curl_exec($ch);
		return (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	}
}
