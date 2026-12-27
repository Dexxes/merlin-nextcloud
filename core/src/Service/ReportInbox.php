<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

use Psr\Log\LoggerInterface;

/**
 * Der Briefkasten der Merlin-Entwickler: eine Merlin-Instanz mit fester
 * Adresse, die Meldungen anderer Instanzen annimmt. Gesendet werden nur
 * Adresse, Kommentar und die zufällige Kennung der Instanz, ohne Konto und
 * ohne Token.
 */
class ReportInbox {
	/** Nur die Instanz unter dieser Domain kann der Briefkasten sein. */
	public const HOST = 'merlin.dexxes.de';
	public const URL = 'https://' . self::HOST . '/api/reports/inbox';
	private const TIMEOUT_SECONDS = 8;

	public function __construct(private LoggerInterface $logger) {
	}

	/** @return int HTTP-Status des Briefkastens, 0 ohne Antwort */
	public function send(string $instance, string $url, string $comment): int {
		$code = $this->post((string) json_encode(['instance' => $instance, 'url' => $url, 'comment' => $comment], JSON_INVALID_UTF8_SUBSTITUTE));
		if ($code !== 200) {
			$this->logger->warning('Meldung nicht weitergeleitet, HTTP ' . $code, ['app' => 'merlin']);
		}
		return $code;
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
