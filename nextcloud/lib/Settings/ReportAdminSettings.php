<?php

declare(strict_types=1);

namespace OCA\Merlin\Settings;

use Merlin\Core\Service\ReportBackendSettings;
use OCA\Merlin\AppInfo\Application;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IL10N;
use OCP\IUserSession;
use OCP\Settings\ISettings;
use OCP\Util;

/**
 * Verwaltungseinstellungen: Meldungs-Backend für „Fehlerhaft dargestellten
 * Artikel melden“.
 */
class ReportAdminSettings implements ISettings {
	public function __construct(
		private IL10N $l,
		private IInitialState $initialState,
		private ReportBackendSettings $reportBackend,
		private IUserSession $userSession,
	) {
	}

	public function getForm(): TemplateResponse {
		$userId = $this->userSession->getUser()?->getUID() ?? '';
		$this->initialState->provideInitialState('reportAdmin', ['url' => $this->reportBackend->url($userId)]);
		Util::addTranslations(Application::APP_ID);

		return new TemplateResponse(Application::APP_ID, 'admin-report');
	}

	public function getSection(): string {
		return Application::APP_ID;
	}

	public function getPriority(): int {
		return 7;
	}

	public function getName(): ?string {
		return $this->l->t('Reporting');
	}
}
