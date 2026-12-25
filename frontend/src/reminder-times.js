// Schnellauswahl für Erinnerungen, dieselben Regeln wie in den Apps und
// Browser-Erweiterungen: Uhrzeiten aus den Einstellungen (Ortszeit), „Heute
// Abend“ entfällt, wenn die Zeit vorbei ist, „Wochenende“ ist der nächste
// Samstag mit der Zeit in der Zukunft, „Nächste Woche“ der nächste Montag nach
// heute.

export const REMINDER_TIME_DEFAULTS = {
	reminderEveningTime: '18:00',
	reminderMorningTime: '09:00',
	reminderWeekendTime: '10:00',
	reminderNextWeekTime: '09:00',
}

/** So kurz vor der Erinnerung gleichen andere Geräte vielleicht nicht mehr rechtzeitig ab. */
export const SYNC_HINT_MS = 30 * 60 * 1000

function at(now, dayOffset, time) {
	const [hours, minutes] = time.split(':').map(Number)
	return new Date(now.getFullYear(), now.getMonth(), now.getDate() + dayOffset, hours, minutes)
}

export function quickReminderChoices(settings = {}, now = new Date()) {
	const time = key => /^\d\d:\d\d$/.test(settings[key]) ? settings[key] : REMINDER_TIME_DEFAULTS[key]
	const weekday = now.getDay() // 0 = Sonntag

	let weekend = at(now, (6 - weekday + 7) % 7, time('reminderWeekendTime'))
	if (weekend <= now) {
		weekend = at(now, 7, time('reminderWeekendTime'))
	}

	return [
		{ id: 'tonight', date: at(now, 0, time('reminderEveningTime')) },
		{ id: 'tomorrow', date: at(now, 1, time('reminderMorningTime')) },
		{ id: 'weekend', date: weekend },
		{ id: 'nextWeek', date: at(now, (8 - weekday) % 7 || 7, time('reminderNextWeekTime')) },
	].filter(choice => choice.date > now)
}
