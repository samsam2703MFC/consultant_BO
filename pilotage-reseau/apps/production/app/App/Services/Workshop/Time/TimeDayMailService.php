<?php
declare(strict_types=1);

namespace App\Services\Workshop\Time;

use App\Core\TransactionManager;
use App\Exceptions\CustomException;
use App\Repositories\Workshop\AuditLogRepository;
use App\Repositories\Workshop\ParamRepository;
use App\Repositories\Workshop\TimeRepository;
use App\Services\Communication\OutgoingMessageService;

/**
 * Godziny zatwierdzonego dnia e-mailem do pracowników : każdy dostaje tylko swoje (wejścia, wyjścia, razem, nadgodziny).
 *
 * Tylko dzień zatwierdzony ; nigdy sam z siebie — wysyła kierownik przy zatwierdzeniu (pole w oknie) albo przyciskiem.
 * Kto dostał już te same godziny, nie dostaje ich drugi raz ; po poprawce odbicia i ponownym zatwierdzeniu wiadomość idzie
 * tylko do osób, których godziny się zmieniły (« Poprawione godziny »). Powód choroby nigdy nie jest w e-mailu.
 * Wysyłka przez wspólną kolejkę (communication_message, MAIL_DELIVERY_MODE), adresy z « E-maile pracowników » (zaszyfrowane).
 */
final class TimeDayMailService
{
    public function __construct(private TimeRepository $repo, private TimeService $time, private TimeSheetMailService $sheets, private OutgoingMessageService $outgoing,
        private ParamRepository $params, private TransactionManager $tx, private AuditLogRepository $log)
    {
    }

    /** Dla okna zatwierdzenia : ilu osobom, kto bez adresu, ile już wysłanych ; pole zaznaczone z góry. */
    public function preview(string $day): array
    {
        $r = $this->split($this->time->day($day));
        return ['checked' => $this->params->get('time.mail_day', '1') === '1', 'to_send' => count($r['send']), 'changed' => count(array_filter($r['send'], fn($s) => $s['corrected'])),
            'already' => $r['already'], 'missing' => $r['missing']];
    }

    /** @return array{queued:int, already:int, missing:list<string>} */
    public function send(string $day, ?int $userId): array
    {
        $out = $this->tx->execute(function () use ($day, $userId) {
            // Wiersz zatwierdzenia zablokowany : dwa kliknięcia naraz nie wysyłają dwa razy, a cofnięcie zatwierdzenia czeka.
            if (!$this->repo->lockValidatedDay($day)) throw new CustomException('Godziny można wysłać dopiero po zatwierdzeniu dnia.', 'errors', 409);
            $r = $this->split($this->time->day($day));
            foreach ($r['send'] as $s) {
                $id = $this->outgoing->queue(['message_type' => 'time_day', 'template' => [], 'recipient' => $s['to'], 'subject' => $s['subject'], 'body' => $s['body'],
                    'variables' => ['employee_id' => $s['employee_id'], 'day' => $day], 'created_by' => 'time_day:' . ($userId ?? 0)]);
                $this->repo->insertDayMail($day, $s['employee_id'], $s['hash'], $id, $userId);
            }
            return ['queued' => count($r['send']), 'already' => $r['already'], 'missing' => $r['missing']];
        });
        if ($out['queued'] > 0) $this->log->record($userId, 'time.day.mail', 'time_day', $day, null, ['queued' => $out['queued'], 'missing' => count($out['missing'])], null);
        return $out;
    }

    /** Zdanie do komunikatu po zatwierdzeniu. */
    public static function sentence(array $r): string
    {
        $s = $r['queued'] > 0 ? 'E-maile w kolejce : ' . $r['queued'] . '.' : ($r['already'] > 0 ? 'E-maile z tymi godzinami były już wysłane.' : 'Nie wysłano e-maili.');
        $m = $r['missing'];
        return $s . ($m ? ' Bez adresu e-mail : ' . implode(', ', array_slice($m, 0, 6)) . (count($m) > 6 ? '…' : '') . '.' : '');
    }

    private function split(array $view): array
    {
        $emails = $this->sheets->emails();
        $last = $this->repo->dayMails($view['day']);
        $company = $this->time->rules()['company'];
        $out = ['send' => [], 'already' => 0, 'missing' => []];
        foreach ($view['people'] as $p) {
            $to = $emails[$p['employee_id']] ?? null;
            if ($to === null) { $out['missing'][] = $p['name']; continue; }
            $lines = self::lines($p);
            $hash = hash('sha256', implode("\n", $lines));
            $prev = $last[$p['employee_id']] ?? null;
            $same = $prev !== null && $prev['content_hash'] === $hash;
            // Te same godziny pod ten sam adres : bez drugiego e-maila. Poprawiony adres : wysyłka jak pierwsza.
            if ($same && ($prev['recipient_email'] === null || strcasecmp($prev['recipient_email'], $to) === 0)) { $out['already']++; continue; }
            $corrected = $prev !== null && !$same;
            $date = date('d.m.Y', strtotime($view['day']));
            $first = trim((string) strtok($p['name'], ' '));
            $out['send'][] = ['employee_id' => $p['employee_id'], 'to' => $to, 'hash' => $hash, 'corrected' => $corrected,
                'subject' => ($corrected ? 'Poprawione godziny pracy — ' : 'Twoje godziny pracy — ') . $date,
                'body' => 'Dzień dobry' . ($first !== '' ? ' ' . $first : '') . ",\n\n"
                    . ($corrected ? 'godziny z dnia ' . $date . " zostały poprawione i ponownie zatwierdzone :\n\n" : 'Twoje godziny z dnia ' . $date . " zostały sprawdzone i zatwierdzone :\n\n")
                    . implode("\n", $lines) . "\n\nJeśli coś się nie zgadza, zgłoś to kierownikowi produkcji.\n\n" . $company . "\n"];
        }
        return $out;
    }

    /** @return list<string> */
    private static function lines(array $p): array
    {
        $lines = [];
        foreach ($p['clocks'] as $c) $lines[] = 'Wejście ' . date('H:i', strtotime($c['in'])) . ' — wyjście ' . ($c['out'] !== null ? date('H:i', strtotime($c['out'])) : '…');
        if ($p['clocks']) {
            $lines[] = 'Razem : ' . TimeService::hm($p['worked']) . ' h (plan ' . TimeService::hm($p['plan']) . ' h)';
            if ($p['overtime'] > 0) $lines[] = 'Nadgodziny : ' . TimeService::hm($p['overtime']) . ' h' . ($p['overtime_reason'] ? ' — ' . $p['overtime_reason']['label'] : '');
        }
        $code = $p['absence']['type'] ?? $p['absence_reason']['code'] ?? null;
        if ($code !== null) $lines[] = in_array($code, TimeService::MAIL_ABSENCES, true) ? ($p['absence']['label'] ?? $p['absence_reason']['label']) : 'Nieobecność zapisana';
        return $lines ?: ['Brak odbić'];
    }
}
