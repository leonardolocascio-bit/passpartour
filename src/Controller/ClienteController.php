<?php

namespace App\Controller;

use App\Entity\Cliente;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ClienteController extends AbstractController
{
    #[Route('/clienti', name: 'app_cliente_index')]
    public function index(EntityManagerInterface $em): Response
    {
        $clienti = $em->getRepository(Cliente::class)->findBy([], ['nome' => 'ASC']);

        return $this->render('cliente/index.html.twig', [
            'clienti' => $clienti,
        ]);
    }

    /** Scheda cliente: anagrafica e dati di fatturazione (per la FatturaPA). */
    #[Route('/clienti/{id}', name: 'app_cliente_scheda', requirements: ['id' => '\d+'])]
    public function scheda(Cliente $cliente, Request $request, EntityManagerInterface $em): Response
    {
        if ($request->isMethod('POST') && $this->isCsrfTokenValid('cliente_salva_' . $cliente->getId(), (string) $request->request->get('_token'))) {
            $campo = static fn (string $nome): ?string => trim((string) $request->request->get($nome)) ?: null;
            $cliente
                ->setNome((string) $campo('nome') ?: $cliente->getNome())
                ->setCognome($campo('cognome'))
                ->setEmail($campo('email'))
                ->setTelefono($campo('telefono'))
                ->setCodiceFiscale($campo('codice_fiscale'))
                ->setRagioneSociale($campo('ragione_sociale'))
                ->setPartitaIva($campo('partita_iva'))
                ->setIndirizzo($campo('indirizzo'))
                ->setCap($campo('cap'))
                ->setCitta($campo('citta'))
                ->setProvincia($campo('provincia'))
                ->setNazione($campo('nazione'))
                ->setPec($campo('pec'))
                ->setCodiceDestinatario($campo('codice_destinatario'))
                ->setNote($campo('note'));
            $em->flush();
            $this->addFlash('success', 'Cliente salvato.');

            return $this->redirectToRoute('app_cliente_scheda', ['id' => $cliente->getId()]);
        }

        return $this->render('cliente/scheda.html.twig', ['cliente' => $cliente]);
    }
}
