<?php

declare(strict_types=1);

namespace Merlin\Core\Service;

use Psr\Log\LoggerInterface;

/**
 * Die zwei Aufrufe der GitHub-API, die Meldungen als Issue brauchen. Das Ziel
 * ist fest api.github.com, das Token geht nirgends sonst hin und wird nie
 * geloggt.
 */
class GitHubIssues {
	private const API = 'https://api.github.com';
	private const TIMEOUT_SECONDS = 8;

	public function __construct(private LoggerInterface $logger) {
	}

	/**
	 * @param string $repo "besitzer/name"
	 * @return array{code: int, data: array<mixed>}|null null, wenn GitHub nicht erreichbar ist
	 */
	public function repository(string $repo, string $token): ?array {
		return $this->request('GET', '/repos/' . $repo, $token);
	}

	/** Ob das Issue angelegt wurde. */
	public function createIssue(string $repo, string $token, string $title, string $body): bool {
		$res = $this->request('POST', '/repos/' . $repo . '/issues', $token, ['title' => $title, 'body' => $body]);
		if ($res !== null && $res['code'] === 201) {
			return true;
		}
		$this->logger->warning('GitHub-Issue nicht angelegt, HTTP ' . ($res['code'] ?? '-'), ['app' => 'merlin']);
		return false;
	}

	/** @return array{code: int, data: array<mixed>}|null */
	protected function request(string $method, string $path, string $token, ?array $json = null): ?array {
		$headers = [
			'Accept: application/vnd.github+json',
			'Authorization: Bearer ' . $token,
			'X-GitHub-Api-Version: 2022-11-28',
		];
		$opts = [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
			CURLOPT_TIMEOUT        => self::TIMEOUT_SECONDS,
			CURLOPT_CONNECTTIMEOUT => self::TIMEOUT_SECONDS,
			CURLOPT_USERAGENT      => 'Merlin',
			CURLOPT_CUSTOMREQUEST  => $method,
		];
		if ($json !== null) {
			$opts[CURLOPT_POSTFIELDS] = (string) json_encode($json, JSON_INVALID_UTF8_SUBSTITUTE);
			$headers[] = 'Content-Type: application/json';
		}
		$opts[CURLOPT_HTTPHEADER] = $headers;

		$ch = curl_init(self::API . $path);
		curl_setopt_array($ch, $opts);
		$response = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$error = curl_error($ch);
		curl_close($ch);

		if ($response === false) {
			$this->logger->warning('GitHub nicht erreichbar: ' . $error, ['app' => 'merlin']);
			return null;
		}
		$data = json_decode((string) $response, true);
		return ['code' => $code, 'data' => is_array($data) ? $data : []];
	}
}
