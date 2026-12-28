<?php

declare(strict_types=1);

namespace Merlin\Standalone\Auth;

use Merlin\Standalone\Db\ApiTokenRepository;
use Merlin\Standalone\Db\PasswordResetRepository;
use Merlin\Standalone\Db\UserRepository;
use Merlin\Standalone\I18n\Translator;
use Merlin\Standalone\Mail\MailerInterface;

final class PasswordResetService {
    public function __construct(
        private readonly UserRepository $users,
        private readonly PasswordResetRepository $resetTokens,
        private readonly ApiTokenRepository $apiTokens,
        private readonly PasswordHasher $hasher,
        private readonly MailerInterface $mailer,
        private readonly string $baseUrl,
        private readonly int $ttlSeconds,
    ) {
    }

    /**
     * Verschickt (falls der User existiert und aktiv ist) eine Reset-Mail.
     * Gibt bewusst kein Ergebnis zurück, das verrät, ob die E-Mail bekannt
     * war - der Aufrufer antwortet dem Client immer identisch, damit sich
     * die Existenz von Accounts nicht per Timing/Response erraten lässt.
     */
    public function requestReset(string $email, Translator $t): void {
        $user = $this->users->findByEmail($email);
        if ($user === null || !(bool) $user['is_active']) {
            return;
        }

        $plainText = bin2hex(random_bytes(32));
        $expiresAt = gmdate('c', time() + $this->ttlSeconds);
        $this->resetTokens->create((int) $user['id'], hash('sha256', $plainText), $expiresAt);

        $link = rtrim($this->baseUrl, '/') . '/password/reset?token=' . $plainText;
        $this->mailer->send(
            $user['email'],
            $t->t('mail.passwordReset.subject'),
            $t->t('mail.passwordReset.body', [
                'name' => $user['username'],
                'link' => $link,
                'minutes' => (int) ($this->ttlSeconds / 60),
            ])
        );
    }

    /**
     * @throws \RuntimeException wenn das Token ungültig/abgelaufen/bereits benutzt ist
     */
    public function resetPassword(string $plainTextToken, string $newPassword): void {
        $tokenHash = hash('sha256', $plainTextToken);
        $resetToken = $this->resetTokens->findValidByHash($tokenHash);
        if ($resetToken === null) {
            throw new \RuntimeException('Invalid or expired token');
        }

        $userId = (int) $resetToken['user_id'];
        $this->users->updatePassword($userId, $this->hasher->hash($newPassword));
        // Auch ältere, noch nicht benutzte Links verfallen.
        $this->resetTokens->deleteForUser($userId);
        // Ein zurückgesetztes Passwort deutet auf ein kompromittiertes Konto
        // hin - alle bestehenden API-Tokens (Basic-Auth-Zugänge der Clients)
        // werden deshalb ebenfalls entwertet, nicht nur die Web-Session.
        $this->apiTokens->revokeAllForUser($userId);
    }
}
