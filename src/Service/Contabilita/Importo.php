<?php

namespace App\Service\Contabilita;

/**
 * Gli importi come li scrive (e li legge) la gente: punto per le migliaia,
 * virgola per i centesimi. "1.250" è milleduecentocinquanta, "1.250,50" ha
 * anche i centesimi, "1250.50" arriva da chi ha la tastiera inglese.
 * (Da BILLICON.)
 *
 * daTesto() porta tutto alla forma del database ("1250.50");
 * inTesto() fa il viaggio inverso per i campi del form.
 */
final class Importo
{
    public static function daTesto(?string $testo): ?string
    {
        $testo = trim((string) $testo);
        if ('' === $testo) {
            return null;
        }

        $testo = str_replace([' ', '€'], '', $testo);
        $ultimaVirgola = strrpos($testo, ',');
        $ultimoPunto = strrpos($testo, '.');

        if (false !== $ultimaVirgola && false !== $ultimoPunto) {
            // Ci sono entrambi: l'ULTIMO è il separatore decimale.
            $testo = $ultimaVirgola > $ultimoPunto
                ? str_replace(',', '.', str_replace('.', '', $testo))
                : str_replace(',', '', $testo);
        } elseif (false !== $ultimoPunto && 1 === preg_match('/^\d{1,3}(\.\d{3})+$/', $testo)) {
            // Solo punti in gruppi di tre: sono le MIGLIAIA all'italiana.
            $testo = str_replace('.', '', $testo);
        } elseif (false !== $ultimaVirgola) {
            $testo = 1 === preg_match('/^\d{1,3}(,\d{3})+$/', $testo)
                ? str_replace(',', '', $testo)
                : str_replace(',', '.', str_replace('.', '', $testo));
        }

        if (!is_numeric($testo) || (float) $testo < 0) {
            return null;
        }

        return number_format((float) $testo, 2, '.', '');
    }

    public static function inTesto(?string $valore): string
    {
        if (null === $valore || '' === trim($valore) || !is_numeric($valore)) {
            return '';
        }

        return number_format((float) $valore, 2, ',', '.');
    }
}
