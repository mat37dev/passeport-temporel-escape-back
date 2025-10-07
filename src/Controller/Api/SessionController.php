<?php

namespace App\Controller\Api;

use App\Entity\Session;
use App\Entity\Player;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Uid\Uuid;

#[Route('/api/session')]
class SessionController extends AbstractController
{
    private function generateSessionCode(): string
    {
        $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 4; $i++) {
            $code .= $characters[random_int(0, strlen($characters) - 1)];
        }
        return $code;
    }

    #[Route('/create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $pseudo = $data['pseudo'] ?? '';

        if (empty($pseudo)) {
            return $this->json(['error' => 'Pseudo requis'], 400);
        }

        // Générer un code unique
        do {
            $code = $this->generateSessionCode();
            $existing = $em->getRepository(Session::class)->findOneBy(['code' => $code]);
        } while ($existing);

        $session = new Session();
        $session->setCode($code);
        $session->setStatus('waiting');
        $session->setCurrentRoom(0);
        $session->setFragments([]);
        $session->setCreatedAt(new DateTimeImmutable());

        $playerId = Uuid::v4()->toRfc4122();
        $player = new Player();
        $player->setPlayerId($playerId);
        $player->setPseudo($pseudo);
        $player->setIsHost(true);
        $player->setConnected(true);
        $player->setSession($session);

        $em->persist($session);
        $em->persist($player);
        $em->flush();

        return $this->json([
            'sessionCode' => $code,
            'playerId' => $playerId,
            'isHost' => true,
        ]);
    }

    #[Route('/join', methods: ['POST'])]
    public function join(Request $request, EntityManagerInterface $em): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $code = strtoupper($data['sessionCode'] ?? '');
        $pseudo = $data['pseudo'] ?? '';

        if (empty($code) || empty($pseudo)) {
            return $this->json(['error' => 'Code et pseudo requis'], 400);
        }

        $session = $em->getRepository(Session::class)->findOneBy(['code' => $code]);
        if (!$session) {
            return $this->json(['error' => 'Session introuvable'], 404);
        }

        if ($session->getPlayers()->count() >= 2) {
            return $this->json(['error' => 'Session complète'], 400);
        }

        $playerId = Uuid::v4()->toRfc4122();
        $player = new Player();
        $player->setPlayerId($playerId);
        $player->setPseudo($pseudo);
        $player->setIsHost(false);
        $player->setConnected(true);
        $player->setSession($session);

        $em->persist($player);
        $em->flush();

        return $this->json([
            'playerId' => $playerId,
            'isHost' => false,
            'session' => $this->formatSession($session),
        ]);
    }

    #[Route('/{code}', methods: ['GET'])]
    public function getSession(string $code, EntityManagerInterface $em): JsonResponse
    {
        $session = $em->getRepository(Session::class)->findOneBy(['code' => strtoupper($code)]);
        if (!$session) {
            return $this->json(['error' => 'Session introuvable'], 404);
        }

        return $this->json($this->formatSession($session));
    }

    #[Route('/{code}/start', methods: ['POST'])]
    public function startGame(string $code, Request $request, EntityManagerInterface $em): JsonResponse
    {
        $playerId = $request->headers->get('X-Player-Id');
        $session = $em->getRepository(Session::class)->findOneBy(['code' => strtoupper($code)]);

        if (!$session) {
            return $this->json(['error' => 'Session introuvable'], 404);
        }

        $player = $em->getRepository(Player::class)->findOneBy(['playerId' => $playerId]);
        if (!$player || !$player->isIsHost()) {
            return $this->json(['error' => 'Seul l\'hôte peut démarrer'], 403);
        }

        if ($session->getPlayers()->count() < 2) {
            return $this->json(['error' => '2 joueurs requis'], 400);
        }

        $session->setStatus('playing');
        $session->setCurrentRoom(1);
        $em->flush();

        return $this->json(['success' => true]);
    }

    private function formatSession(Session $session): array
    {
        $players = [];
        foreach ($session->getPlayers() as $player) {
            $players[] = [
                'id' => $player->getPlayerId(),
                'pseudo' => $player->getPseudo(),
                'isHost' => $player->isHost(),
                'connected' => $player->isConnected(),
            ];
        }

        return [
            'code' => $session->getCode(),
            'status' => $session->getStatus(),
            'currentRoom' => $session->getCurrentRoom(),
            'fragments' => $session->getFragments(),
            'createdAt' => $session->getCreatedAt()->format('c'),
            'players' => $players,
        ];
    }
}
