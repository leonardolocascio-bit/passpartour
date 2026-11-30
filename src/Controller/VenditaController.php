<?php

namespace App\Controller;

use App\Entity\Attivita;
use App\Entity\Cliente;
use App\Entity\CostoVendita;
use App\Entity\Fornitore;
use App\Entity\PagamentoVendita;
use App\Entity\Preventivo;
use App\Entity\Vendita;
use App\Enum\StatoLead;
use App\Enum\StatoPreventivo;
use App\Enum\StatoVendita;
use App\Enum\TipoAttivita;
use App\Service\Contabilita\GeneratoreFatture;
use App\Service\Contabilita\VenditaCashflowSync;
use App\Service\PreventivoCalculator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Vendite: il preventivo accettato diventa pratica di vendita (e il lead
 * diventa cliente, conservando la storicità). Pipeline fino alla conclusione;
 * scadenze di pagamento e attività operative generano promemoria in Agenda.
 */
class VenditaController extends AbstractController
{
    #[Route('/vendite', name: 'app_vendita_index')]
    public function index(EntityManagerInterface $em): Response
    {
        $vendite = $em->getRepository(Vendita::class)->findBy([], ['createdAt' => 'DESC']);

        $perStato = array_fill_keys(array_map(static fn ($s) => $s->value, StatoVendita::cases()), 0);
        foreach ($vendite as $v) {
            ++$perStato[$v->getStato()->value];
        }

        return $this->render('vendita/index.html.twig', [
            'vendite' => $vendite,
            'perStato' => $perStato,
            'stati' => StatoVendita::cases(),
        ]);
    }

    /** Preventivo accettato → vendita; il lead diventa cliente in automatico. */
    #[Route('/preventivi/{id}/vendita', name: 'app_preventivo_vendita', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function trasforma(Preventivo $preventivo, Request $request, EntityManagerInterface $em, PreventivoCalculator $calc): Response
    {
        if (!$this->isCsrfTokenValid('preventivo_vendita_' . $preventivo->getId(), (string) $request->request->get('_token'))) {
            return $this->redirectToRoute('app_preventivo_scheda', ['id' => $preventivo->getId()]);
        }

        $esistente = $em->getRepository(Vendita::class)->findOneBy(['preventivo' => $preventivo]);
        if ($esistente !== null) {
            $this->addFlash('success', 'Questo preventivo è già una vendita.');

            return $this->redirectToRoute('app_vendita_scheda', ['id' => $esistente->getId()]);
        }

        $preventivo->setStato(StatoPreventivo::ACCETTATO);

        $lead = $preventivo->getLead();
        $cliente = $preventivo->getCliente() ?? $lead?->getCliente();
        if ($cliente === null && $lead !== null) {
            // lead → cliente: anagrafica creata dai dati del lead, storicità conservata
            $cliente = (new Cliente())
                ->setNome($lead->getNome())->setCognome($lead->getCognome())
                ->setEmail($lead->getEmail())->setTelefono($lead->getTelefono());
            $em->persist($cliente);
            $lead->setCliente($cliente);
        }
        $lead?->setStato(StatoLead::VINTO);
        $preventivo->setCliente($cliente);

        $prezzo = $calc->prezzoRappresentativo($preventivo);
        $margine = $calc->commissioniRappresentative($preventivo);
        $vendita = (new Vendita())
            ->setTitolo($preventivo->getTitolo() ?: $preventivo->getNumero())
            ->setPreventivo($preventivo)
            ->setLead($lead)
            ->setCliente($cliente)
            ->setImportoTotale($prezzo !== null ? number_format($prezzo, 2, '.', '') : null)
            ->setCostoFornitore($prezzo !== null && $margine !== null ? number_format($prezzo - $margine, 2, '.', '') : null)
            ->setMargine($margine !== null ? number_format($margine, 2, '.', '') : null);
        // il costo fornitore stimato diventa la prima riga costi (previsione cash flow)
        if ($vendita->getCostoFornitore() !== null && (float) $vendita->getCostoFornitore() > 0) {
            $vendita->addRigaCosto((new CostoVendita())
                ->setDescrizione('Fornitore / tour operator')
                ->setImponibile($vendita->getCostoFornitore()));
        }
        $em->persist($vendita);
        $em->flush();

        $this->addFlash('success', 'Vendita creata: ora imposta piano pagamenti e attività operative.');

        return $this->redirectToRoute('app_vendita_scheda', ['id' => $vendita->getId()]);
    }

    /** Manda in fatturazione le rate non ancora fatturate della pratica. */
    #[Route('/vendite/{id}/fattura', name: 'app_vendita_fattura', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function inviaAFatturazione(Vendita $vendita, Request $request, EntityManagerInterface $em, GeneratoreFatture $generatore): Response
    {
        if ($this->isCsrfTokenValid('vendita_fattura_' . $vendita->getId(), (string) $request->request->get('_token'))) {
            $fattura = $generatore->daVendita($vendita);
            if (null === $fattura) {
                $this->addFlash('error', $vendita->getCliente() === null
                    ? 'La pratica non ha un cliente: collega il cliente prima di fatturare.'
                    : 'Nessuna rata da fatturare: sono già tutte collegate a una fattura.');
            } else {
                $em->flush();
                $this->addFlash('success', 'Fattura preparata (da emettere): controlla le righe ed emettila.');

                return $this->redirectToRoute('app_contabilita_fattura', ['id' => $fattura->getId()]);
            }
        }

        return $this->redirectToRoute('app_vendita_scheda', ['id' => $vendita->getId()]);
    }

    #[Route('/vendite/{id}', name: 'app_vendita_scheda', requirements: ['id' => '\d+'])]
    public function scheda(Vendita $vendita, EntityManagerInterface $em): Response
    {
        $attivita = [];
        if ($vendita->getLead() !== null) {
            $attivita = $em->getRepository(Attivita::class)->findBy(
                ['lead' => $vendita->getLead(), 'tipo' => [TipoAttivita::PAGAMENTO, TipoAttivita::OPERATIVA, TipoAttivita::FATTURA]],
                ['dataScadenza' => 'ASC'],
            );
        }

        return $this->render('vendita/scheda.html.twig', [
            'vendita' => $vendita,
            'attivita' => $attivita,
            'stati' => StatoVendita::cases(),
            'fornitori' => $em->getRepository(Fornitore::class)->findBy([], ['ragioneSociale' => 'ASC']),
        ]);
    }

    /** Salva stato, importo, note, piano pagamenti e costi (sincronizzando Agenda e prima nota). */
    #[Route('/vendite/{id}/salva', name: 'app_vendita_salva', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function salva(Vendita $vendita, Request $request, EntityManagerInterface $em, VenditaCashflowSync $sync): Response
    {
        if (!$this->isCsrfTokenValid('vendita_salva_' . $vendita->getId(), (string) $request->request->get('_token'))) {
            return $this->redirectToRoute('app_vendita_scheda', ['id' => $vendita->getId()]);
        }

        $statoPrima = $vendita->getStato();
        $vendita->setStato(StatoVendita::tryFrom((string) $request->request->get('stato')) ?? $statoPrima);

        $importo = str_replace(',', '.', trim((string) $request->request->get('importo_totale')));
        $vendita->setImportoTotale(is_numeric($importo) ? number_format((float) $importo, 2, '.', '') : null);
        $vendita->setNote(trim((string) $request->request->get('note')) ?: null);

        // economics: costo fornitore + margine (se vuoto, derivato da importo − costo)
        $costo = str_replace(',', '.', trim((string) $request->request->get('costo_fornitore')));
        $vendita->setCostoFornitore(is_numeric($costo) ? number_format((float) $costo, 2, '.', '') : null);
        $margine = str_replace(',', '.', trim((string) $request->request->get('margine')));
        if (is_numeric($margine)) {
            $vendita->setMargine(number_format((float) $margine, 2, '.', ''));
        } elseif ($vendita->getImportoTotale() !== null && $vendita->getCostoFornitore() !== null) {
            $vendita->setMargine(number_format((float) $vendita->getImportoTotale() - (float) $vendita->getCostoFornitore(), 2, '.', ''));
        } else {
            $vendita->setMargine(null);
        }

        $righe = json_decode((string) $request->request->get('pagamenti_json'), true);
        if (\is_array($righe)) {
            $this->sincronizzaPagamenti($vendita, $righe, $em, $sync);
        }
        $costi = json_decode((string) $request->request->get('costi_json'), true);
        if (\is_array($costi)) {
            $this->sincronizzaCosti($vendita, $costi, $em, $sync);
        }
        $sync->sincronizza($vendita);

        // conclusione pratica → promemoria «emetti fattura» (una volta sola)
        if ($vendita->getStato() === StatoVendita::CONCLUSA && $statoPrima !== StatoVendita::CONCLUSA
            && $vendita->getLead() !== null) {
            $em->persist((new Attivita())
                ->setLead($vendita->getLead())
                ->setTipo(TipoAttivita::FATTURA)
                ->setTitolo('Emettere fattura · ' . $vendita->getTitolo())
                ->setDataScadenza(new \DateTimeImmutable('today'))
                ->setAssegnatario($this->getUser() instanceof \App\Entity\Utente ? $this->getUser() : null)
                ->setAutomatica(true));
        }

        $em->flush();
        $this->addFlash('success', 'Vendita aggiornata.');

        return $this->redirectToRoute('app_vendita_scheda', ['id' => $vendita->getId()]);
    }

    /** Aggiunge un'attività operativa (solo lato agenzia) con promemoria in Agenda. */
    #[Route('/vendite/{id}/attivita', name: 'app_vendita_attivita', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function nuovaAttivita(Vendita $vendita, Request $request, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('vendita_attivita_' . $vendita->getId(), (string) $request->request->get('_token'))
            && $vendita->getLead() !== null) {
            $titolo = trim((string) $request->request->get('titolo'));
            if ($titolo !== '') {
                $attivita = (new Attivita())
                    ->setLead($vendita->getLead())
                    ->setTipo(TipoAttivita::OPERATIVA)
                    ->setTitolo($titolo)
                    ->setAssegnatario($this->getUser() instanceof \App\Entity\Utente ? $this->getUser() : null);
                if ($data = (string) $request->request->get('scadenza')) {
                    try {
                        $attivita->setDataScadenza(new \DateTimeImmutable($data));
                    } catch (\Exception) {
                    }
                }
                $em->persist($attivita);
                $em->flush();
                $this->addFlash('success', 'Attività operativa aggiunta (la trovi anche in Agenda).');
            }
        }

        return $this->redirectToRoute('app_vendita_scheda', ['id' => $vendita->getId()]);
    }

    /**
     * Allinea le righe PagamentoVendita (e i promemoria Agenda) all'editor:
     * crea le righe nuove, aggiorna le esistenti (incassato = promemoria
     * completato), elimina le rimosse insieme a promemoria e movimento.
     */
    private function sincronizzaPagamenti(Vendita $vendita, array $righe, EntityManagerInterface $em, VenditaCashflowSync $sync): void
    {
        $lead = $vendita->getLead();

        /** @var array<int, PagamentoVendita> $esistenti */
        $esistenti = [];
        foreach ($vendita->getRighePagamento() as $r) {
            $esistenti[$r->getId()] = $r;
        }

        $tenute = [];
        $ordine = 0;
        foreach ($righe as $r) {
            if (!\is_array($r)) {
                continue;
            }
            $descrizione = mb_substr(trim((string) ($r['descrizione'] ?? '')), 0, 180);
            $importoGrezzo = str_replace(',', '.', (string) ($r['importo'] ?? ''));
            $importo = is_numeric($importoGrezzo) ? number_format((float) $importoGrezzo, 2, '.', '') : null;
            if ($descrizione === '' && $importo === null) {
                continue; // riga vuota
            }

            $id = (int) ($r['id'] ?? 0);
            $riga = $esistenti[$id] ?? null;
            if ($riga === null) {
                $riga = new PagamentoVendita();
                $vendita->addRigaPagamento($riga);
                $em->persist($riga);
            }
            $tenute[] = $riga;

            $scadenza = null;
            if (($scadenzaStr = (string) ($r['scadenza'] ?? '')) !== '') {
                try {
                    $scadenza = new \DateTimeImmutable($scadenzaStr);
                } catch (\Exception) {
                }
            }
            $incassato = !empty($r['incassato']);

            $riga->setDescrizione($descrizione)->setImporto($importo)->setScadenza($scadenza)->setOrdine($ordine++);
            if ($incassato && !$riga->isIncassato()) {
                $riga->setDataIncasso(new \DateTimeImmutable('today'));
            } elseif (!$incassato) {
                $riga->setDataIncasso(null);
            }
            $riga->setIncassato($incassato);

            // promemoria in Agenda per le scadenze
            if ($lead !== null && $scadenza !== null) {
                $titolo = 'Pagamento: ' . ($descrizione ?: $vendita->getTitolo())
                    . ($importo !== null ? ' · € ' . number_format((float) $importo, 2, ',', '.') : '');
                $attivita = $riga->getAttivita();
                if ($attivita === null) {
                    $attivita = (new Attivita())->setLead($lead)->setTipo(TipoAttivita::PAGAMENTO)->setAutomatica(true);
                    $em->persist($attivita);
                    $riga->setAttivita($attivita);
                }
                $attivita->setTitolo($titolo)->setDataScadenza($scadenza)->setCompletata($incassato);
            } elseif ($riga->getAttivita() !== null) {
                // scadenza tolta → via il promemoria
                $em->remove($riga->getAttivita());
                $riga->setAttivita(null);
            }
        }

        // righe rimosse → via promemoria e movimento di prima nota
        foreach ($esistenti as $riga) {
            if (!\in_array($riga, $tenute, true)) {
                if ($riga->getAttivita() !== null && $riga->getAttivita()->getTipo() === TipoAttivita::PAGAMENTO) {
                    $em->remove($riga->getAttivita());
                }
                $sync->rimuoviMovimentoDi($riga);
                $vendita->removeRigaPagamento($riga);
            }
        }
    }

    /** Allinea le righe CostoVendita all'editor dei costi fornitore. */
    private function sincronizzaCosti(Vendita $vendita, array $righe, EntityManagerInterface $em, VenditaCashflowSync $sync): void
    {
        /** @var array<int, CostoVendita> $esistenti */
        $esistenti = [];
        foreach ($vendita->getRigheCosto() as $r) {
            $esistenti[$r->getId()] = $r;
        }

        $tenute = [];
        $ordine = 0;
        foreach ($righe as $r) {
            if (!\is_array($r)) {
                continue;
            }
            $descrizione = mb_substr(trim((string) ($r['descrizione'] ?? '')), 0, 180);
            $imponibileGrezzo = str_replace(',', '.', (string) ($r['imponibile'] ?? ''));
            $imponibile = is_numeric($imponibileGrezzo) ? number_format((float) $imponibileGrezzo, 2, '.', '') : null;
            if ($descrizione === '' && $imponibile === null) {
                continue;
            }

            $id = (int) ($r['id'] ?? 0);
            $riga = $esistenti[$id] ?? null;
            if ($riga === null) {
                $riga = new CostoVendita();
                $vendita->addRigaCosto($riga);
                $em->persist($riga);
            }
            $tenute[] = $riga;

            $scadenza = null;
            if (($scadenzaStr = (string) ($r['scadenza'] ?? '')) !== '') {
                try {
                    $scadenza = new \DateTimeImmutable($scadenzaStr);
                } catch (\Exception) {
                }
            }
            $pagato = !empty($r['pagato']);
            $iva = str_replace(',', '.', (string) ($r['iva'] ?? '0'));

            $riga->setDescrizione($descrizione)
                ->setImponibile($imponibile)
                ->setIva(is_numeric($iva) && (float) $iva >= 0 && (float) $iva <= 99 ? $iva : '0')
                ->setScadenza($scadenza)
                ->setOrdine($ordine++)
                ->setFornitore(($fid = (int) ($r['fornitoreId'] ?? 0)) > 0 ? $em->getRepository(Fornitore::class)->find($fid) : null);
            if ($pagato && !$riga->isPagato()) {
                $riga->setDataPagamento(new \DateTimeImmutable('today'));
            } elseif (!$pagato) {
                $riga->setDataPagamento(null);
            }
            $riga->setPagato($pagato);
        }

        foreach ($esistenti as $riga) {
            if (!\in_array($riga, $tenute, true)) {
                $sync->rimuoviMovimentoDi($riga);
                $vendita->removeRigaCosto($riga);
            }
        }
    }
}
