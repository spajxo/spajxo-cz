<?php

namespace App\Controller;

use App\Hlasovani\Poll;
use App\Hlasovani\Tally;
use App\Losovani\PastedComments;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Instagram-style poll counted from pasted comments ("@username | text" lines, as for /losovani),
 * styled after Bistro Višňovka.
 */
class HlasovaniController extends AbstractController
{
    public function __construct(
        private readonly Tally $tally,
    ) {
    }

    #[Route('/hlasovani', name: 'hlasovani', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $result = null;
        $error = null;

        if ($request->isMethod('POST')) {
            try {
                $poll = Poll::fromRequest($request);
                $post = PastedComments::parse($request->request->getString('pasted'));
                $result = ['post' => $post, 'poll' => $poll] + $this->tally->run($post, $poll);
            } catch (\InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }

        $response = $this->render('hlasovani/index.html.twig', [
            'form' => $request->request->all(),
            'submitted' => $request->isMethod('POST'),
            'result' => $result,
            'error' => $error,
            'prompt' => PastedComments::PROMPT,
        ]);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
