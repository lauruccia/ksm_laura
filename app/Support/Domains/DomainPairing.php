<?php

namespace App\Support\Domains;

use App\Models\Domain;
use App\Models\DomainName;

/**
 * Lo stesso nome vive in due pagine: Nomi a dominio (la vetrina) e Domini
 * (il puntamento a KSM). Eliminarlo da una non lo toglie dall'altra: qui si
 * dice quali nomi restano sull'altra pagina, per avvisare.
 */
final class DomainPairing
{
    /**
     * I nomi, fra quelli dati, che sono anche in Domini.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    public static function inDomains(array $names): array
    {
        return $names === [] ? [] : Domain::query()->whereIn('domain', $names)->orderBy('domain')->pluck('domain')->all();
    }

    /**
     * I domini, fra quelli dati, che sono anche in Nomi a dominio.
     *
     * @param  list<string>  $hosts
     * @return list<string>
     */
    public static function inNames(array $hosts): array
    {
        return $hosts === [] ? [] : DomainName::query()->whereIn('name', array_map('strtolower', $hosts))->orderBy('name')->pluck('name')->all();
    }

    /** Elenco breve per i messaggi: i primi nomi e "e altri N". */
    public static function list(array $names, int $max = 10): string
    {
        return implode(', ', array_slice($names, 0, $max)).(count($names) > $max ? ' e altri '.(count($names) - $max) : '');
    }

    /** Avviso dopo l'eliminazione da Nomi a dominio. */
    public static function warningAfterNameDelete(array $leftInDomains): ?string
    {
        if ($leftInDomains === []) {
            return null;
        }

        return trans_choice(
            'Attenzione: :count dominio eliminato da Nomi a dominio è ancora in Domini e continua a puntare a KSM (:names). Se non deve più aprire KSM, eliminalo anche da Domini.|Attenzione: :count domini eliminati da Nomi a dominio sono ancora in Domini e continuano a puntare a KSM (:names). Se non devono più aprire KSM, eliminali anche da Domini.',
            count($leftInDomains),
            ['names' => self::list($leftInDomains)]
        );
    }

    /** Avviso dopo l'eliminazione da Domini. */
    public static function warningAfterDomainDelete(array $leftInNames): ?string
    {
        if ($leftInNames === []) {
            return null;
        }

        return trans_choice(
            'Attenzione: :count dominio eliminato da Domini è ancora in Nomi a dominio e resta nella vetrina pubblica (:names). Se non deve più comparire, eliminalo anche da Nomi a dominio.|Attenzione: :count domini eliminati da Domini sono ancora in Nomi a dominio e restano nella vetrina pubblica (:names). Se non devono più comparire, eliminali anche da Nomi a dominio.',
            count($leftInNames),
            ['names' => self::list($leftInNames)]
        );
    }
}
