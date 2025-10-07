<?php

namespace App\Controller\Api;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/api/realtime')]
class RealtimeController extends AbstractController
{
    #[Route('', methods: ['POST'])]
    public function publish(Request $request, HubInterface $hub): Response
    {
        $data = json_decode($request->getContent(), true);
        $sessionCode = $data['sessionCode'] ?? '';

        // Publier sur le topic de la session
        $update = new Update(
            "session/$sessionCode",
            json_encode($data)
        );

        $hub->publish($update);

        return $this->json(['success' => true]);
    }
}
