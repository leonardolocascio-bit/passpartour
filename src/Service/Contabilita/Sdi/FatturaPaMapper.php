<?php

namespace App\Service\Contabilita\Sdi;

use App\Entity\Fattura;
use App\Entity\ProfiloAgenzia;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Traduce una Fattura nella struttura FatturaPA (dal materiale predisposto in
 * BILLICON). Produce una rappresentazione intermedia come array annidato
 * (toArray), da cui si ottengono sia il JSON (per l'API OpenAPI) sia l'XML
 * FatturaPA (toXml): l'array come sorgente unica evita di duplicare il
 * mapping in due formati.
 *
 * NB: sottoinsieme fedele ma non completo dello schema ministeriale,
 * sufficiente per una fattura ordinaria immediata (TD01) verso privati.
 */
class FatturaPaMapper
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return array<string, mixed> */
    public function toArray(Fattura $fattura): array
    {
        $cliente = $fattura->getCliente();
        if (null === $cliente) {
            throw new \InvalidArgumentException('La fattura non ha un cliente: impossibile costruire la FatturaPA.');
        }
        $cedente = $this->em->getRepository(ProfiloAgenzia::class)->findOneBy([]);
        if (null === $cedente || !$cedente->eCompleto()) {
            throw new \InvalidArgumentException('Completa il profilo agenzia in Impostazioni (denominazione e P.IVA) prima di generare la FatturaPA.');
        }

        $codiceDest = $cliente->getCodiceDestinatario() ?: '0000000';

        $datiTrasmissione = [
            'IdTrasmittente' => [
                'IdPaese' => 'IT',
                'IdCodice' => $cedente->getPartitaIva(),
            ],
            'ProgressivoInvio' => (string) $fattura->getNumero(),
            'FormatoTrasmissione' => 'FPR12',
            'CodiceDestinatario' => $codiceDest,
        ];
        // Se il destinatario non ha un canale accreditato (0000000) ma ha una
        // PEC, la si indica come recapito alternativo.
        if ('0000000' === $codiceDest && $cliente->getPec()) {
            $datiTrasmissione['PECDestinatario'] = $cliente->getPec();
        }

        return [
            'FatturaElettronicaHeader' => [
                'DatiTrasmissione' => $datiTrasmissione,
                'CedentePrestatore' => [
                    'DatiAnagrafici' => array_filter([
                        'IdFiscaleIVA' => [
                            'IdPaese' => 'IT',
                            'IdCodice' => $cedente->getPartitaIva(),
                        ],
                        'CodiceFiscale' => $cedente->getCodiceFiscale(),
                        'Anagrafica' => [
                            'Denominazione' => $cedente->getDenominazione(),
                        ],
                        'RegimeFiscale' => $cedente->getRegimeFiscale(),
                    ], static fn ($v) => null !== $v),
                    'Sede' => [
                        'Indirizzo' => (string) $cedente->getIndirizzo(),
                        'CAP' => (string) $cedente->getCap(),
                        'Comune' => (string) $cedente->getComune(),
                        'Provincia' => (string) $cedente->getProvincia(),
                        'Nazione' => $cedente->getNazione(),
                    ],
                ],
                'CessionarioCommittente' => [
                    'DatiAnagrafici' => $this->datiAnagraficiCliente($cliente),
                    'Sede' => array_filter([
                        'Indirizzo' => $cliente->getIndirizzo(),
                        'CAP' => $cliente->getCap(),
                        'Comune' => $cliente->getCitta(),
                        'Provincia' => $cliente->getProvincia(),
                        'Nazione' => $cliente->getNazione() ?: 'IT',
                    ], static fn ($v) => null !== $v && '' !== $v),
                ],
            ],
            'FatturaElettronicaBody' => [
                'DatiGenerali' => [
                    'DatiGeneraliDocumento' => [
                        'TipoDocumento' => 'TD01',
                        'Divisa' => 'EUR',
                        'Data' => $fattura->getData()->format('Y-m-d'),
                        'Numero' => (string) $fattura->getNumero(),
                        'ImportoTotaleDocumento' => $this->dec($fattura->getTotale()),
                    ],
                ],
                'DatiBeniServizi' => [
                    'DettaglioLinee' => $this->dettaglioLinee($fattura),
                    'DatiRiepilogo' => $this->datiRiepilogo($fattura),
                ],
            ],
        ];
    }

    /** Serializza la fattura in JSON (payload per l'API OpenAPI). */
    public function toJson(Fattura $fattura): string
    {
        return json_encode($this->toArray($fattura), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** Serializza la fattura in XML FatturaPA. */
    public function toXml(Fattura $fattura): string
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        $root = $dom->createElement('FatturaElettronica');
        $root->setAttribute('versione', 'FPR12');
        $dom->appendChild($root);

        $this->arrayToXml($dom, $root, $this->toArray($fattura));

        return (string) $dom->saveXML();
    }

    /** @return array<string, mixed> */
    private function datiAnagraficiCliente(\App\Entity\Cliente $cliente): array
    {
        $dati = [];
        if ($cliente->getPartitaIva()) {
            $dati['IdFiscaleIVA'] = [
                'IdPaese' => 'IT',
                'IdCodice' => $cliente->getPartitaIva(),
            ];
        }
        if ($cliente->getCodiceFiscale()) {
            $dati['CodiceFiscale'] = $cliente->getCodiceFiscale();
        }
        $dati['Anagrafica'] = [
            'Denominazione' => $cliente->denominazione(),
        ];

        return $dati;
    }

    /** @return list<array<string, string>> */
    private function dettaglioLinee(Fattura $fattura): array
    {
        $linee = [];
        $n = 1;
        foreach ($fattura->getRighe() as $riga) {
            $linea = [
                'NumeroLinea' => (string) $n,
                'Descrizione' => $riga->getDescrizione(),
                'Quantita' => $this->dec($riga->getQuantita()),
                'PrezzoUnitario' => $this->dec($riga->getPrezzoUnitario()),
                'PrezzoTotale' => $this->dec($riga->getImponibileRiga()),
                'AliquotaIVA' => $this->dec($riga->getAliquotaIva()),
            ];
            if (null !== $riga->getNatura()) {
                $linea['Natura'] = $riga->getNatura();
            }
            $linee[] = $linea;
            ++$n;
        }

        return $linee;
    }

    /**
     * Raggruppa gli imponibili per aliquota (e natura): una riga di riepilogo
     * per ciascuna combinazione presente in fattura. Per le aliquote a zero
     * la Natura è obbligatoria nel tracciato.
     *
     * @return list<array<string, string>>
     */
    private function datiRiepilogo(Fattura $fattura): array
    {
        /** @var array<string, array{imponibile: int, imposta: int, natura: ?string}> $gruppi */
        $gruppi = [];

        foreach ($fattura->getRighe() as $riga) {
            $aliquota = $this->dec($riga->getAliquotaIva());
            $chiave = $aliquota . '|' . ($riga->getNatura() ?? '');
            $imponibileCent = $riga->imponibileCentesimi();
            $impostaCent = (int) round($imponibileCent * (float) $riga->getAliquotaIva() / 100);

            $gruppi[$chiave] ??= ['imponibile' => 0, 'imposta' => 0, 'natura' => $riga->getNatura()];
            $gruppi[$chiave]['imponibile'] += $imponibileCent;
            $gruppi[$chiave]['imposta'] += $impostaCent;
        }

        $riepilogo = [];
        foreach ($gruppi as $chiave => $importi) {
            $voce = [
                'AliquotaIVA' => explode('|', $chiave)[0],
            ];
            if (null !== $importi['natura']) {
                $voce['Natura'] = $importi['natura'];
            }
            $voce['ImponibileImporto'] = number_format($importi['imponibile'] / 100, 2, '.', '');
            $voce['Imposta'] = number_format($importi['imposta'] / 100, 2, '.', '');
            $riepilogo[] = $voce;
        }

        return $riepilogo;
    }

    /** @param array<string, mixed> $data */
    private function arrayToXml(\DOMDocument $dom, \DOMElement $parent, array $data): void
    {
        foreach ($data as $key => $value) {
            if (\is_array($value) && array_is_list($value) && [] !== $value) {
                foreach ($value as $item) {
                    $child = $dom->createElement((string) $key);
                    $parent->appendChild($child);
                    $this->arrayToXml($dom, $child, $item);
                }
            } elseif (\is_array($value)) {
                $child = $dom->createElement((string) $key);
                $parent->appendChild($child);
                $this->arrayToXml($dom, $child, $value);
            } else {
                $parent->appendChild($dom->createElement(
                    (string) $key,
                    htmlspecialchars((string) $value, ENT_XML1)
                ));
            }
        }
    }

    /** Normalizza un importo/quantità in stringa decimale con 2 cifre. */
    private function dec(string $valore): string
    {
        return number_format((float) $valore, 2, '.', '');
    }
}
