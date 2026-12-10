<?php

declare(strict_types=1);

namespace Marketing\Service;

use Marketing\Support\CockpitClient;
use Marketing\Support\Config;
use Throwable;

/**
 * Les types de clients qu'une campagne peut viser (étape « Cible », particuliers) — 10/12/2026.
 *
 * Sam : « régulariser les types de client avec la fidélité » ; choix « Profils clients + dernier passage ». La liste de
 * référence est celle du Cockpit : les profils de Fidélité › Profils clients (réglables là-bas) puis « À risque » et
 * « Endormis ». Elle se lit par son API (GET /fidelite/types-clients, CockpitClient) ; le module n'en tient pas de
 * liste à lui. La dernière lecture réussie est gardée (`CLIENT_TYPES_COPY` de mar_variable) : un Cockpit muet laisse
 * la liste d'hier, datée, et ne bloque ni l'étape ni l'enregistrement d'une campagne.
 */
final class ClientTypeService
{
    public const COPY     = 'CLIENT_TYPES_COPY';
    public const FRESH_S  = 1800;    // une copie de moins de 30 minutes sert sans appel
    public const PATH     = '/fidelite/types-clients';

    /**
     * La liste : `types` [{key, label, color_hex, family, condition, clients}], `source` cockpit | copie | aucune,
     * `read_at` (ISO, la lecture d'où vient la liste), `error` (le dernier échec, ou null), `clients`, `window_days`,
     * `memory_days`.
     *
     * @return array<string, mixed>
     */
    public function list(bool $fresh = false): array
    {
        $copy = $this->copy();
        if (!$fresh && $copy !== null && (time() - strtotime((string) $copy['read_at'])) < self::FRESH_S) {
            return $copy + ['source' => 'copie', 'error' => null];
        }
        try {
            $read = $this->normalise(CockpitClient::get(self::PATH));
        } catch (Throwable $e) {
            return $copy !== null
                ? $copy + ['source' => 'copie', 'error' => $e->getMessage()]
                : ['types' => [], 'read_at' => null, 'clients' => null, 'window_days' => null, 'memory_days' => null, 'source' => 'aucune', 'error' => $e->getMessage()];
        }
        try {
            Config::put(self::COPY, $read, 'marketing', null, 'Dernière lecture des types de clients du Cockpit (étape Cible des campagnes).');
        } catch (Throwable) {
            // Garder la copie n'est qu'un confort : la liste lue sert quand même.
        }

        return $read + ['source' => 'cockpit', 'error' => null];
    }

    /**
     * Les types connus SANS appel au Cockpit (la dernière copie), par clé — l'enregistrement d'une campagne s'en sert.
     *
     * @return array<string, array{key:string, label:string, color_hex:?string}>
     */
    public function knownWithoutCall(): array
    {
        $out = [];
        foreach ($this->copy()['types'] ?? [] as $type) {
            $out[$type['key']] = ['key' => $type['key'], 'label' => $type['label'], 'color_hex' => $type['color_hex']];
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    private function copy(): ?array
    {
        $value = Config::value(self::COPY);
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) && isset($value['types'], $value['read_at']) && is_array($value['types']) ? $value : null;
    }

    /**
     * La réponse du Cockpit, ramenée à la forme du module (snake_case, champs typés). Un type sans clé ni nom est
     * écarté ; une couleur qui n'est pas « #rrggbb » devient null.
     *
     * @param  array<mixed> $raw
     * @return array<string, mixed>
     */
    public function normalise(array $raw): array
    {
        $types = [];
        foreach (is_array($raw['types'] ?? null) ? $raw['types'] : [] as $t) {
            if (!is_array($t)) {
                continue;
            }
            $key   = (string) ($t['cle'] ?? '');
            $label = trim((string) ($t['nom'] ?? ''));
            if (preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/', $key) !== 1 || $label === '' || isset($types[$key])) {
                continue;
            }
            $color = (string) ($t['couleur'] ?? '');
            $types[$key] = [
                'key'       => $key,
                'label'     => mb_substr($label, 0, 80),
                'color_hex' => preg_match('/^#[0-9A-Fa-f]{6}$/', $color) === 1 ? $color : null,
                'family'    => ($t['famille'] ?? '') === 'recence' ? 'recence' : 'profil',
                'condition' => is_string($t['condition'] ?? null) ? $t['condition'] : null,
                'clients'   => is_numeric($t['clients'] ?? null) ? (int) $t['clients'] : null,
            ];
        }

        return [
            'types'       => array_values($types),
            'read_at'     => gmdate('Y-m-d\TH:i:s\Z'),
            'clients'     => is_numeric($raw['clients'] ?? null) ? (int) $raw['clients'] : null,
            'window_days' => is_numeric($raw['fenetre'] ?? null) ? (int) $raw['fenetre'] : null,
            'memory_days' => is_numeric($raw['memoire'] ?? null) ? (int) $raw['memoire'] : null,
        ];
    }
}
