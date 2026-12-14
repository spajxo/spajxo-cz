<?php

namespace App\Controller;

use App\Losovani\Criteria;
use App\Losovani\Draw;
use App\Losovani\PastedComments;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Giveaway draw over comments pasted as "@username | text" lines, usually Claude's transcription
 * of comment screenshots. The Instagram API was dropped: in development mode it only returns
 * comments of accounts with a role on the Meta app.
 */
class LosovaniController extends AbstractController
{
    /**
     * The same draw in the look of each account it is run for: theme class in app.css, logo, account
     * excluded by default so its own replies cannot win, and the winner shown in an embroidery hoop
     * or on a café ticket.
     */
    private const array BRANDS = [
        'losovani' => [
            'name' => 'Verčinc výšivky',
            'theme' => 'theme-vysivky',
            'logo' => 'images/vercinc-vysivky-logo.webp',
            'tagline' => 'Vyšijeme to poctivě, stejně jako losování 🧵',
            'account' => '@vercinc_vysivky',
            'fonts' => 'https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Nunito:wght@400;600;700&family=Special+Elite&display=swap',
            'confetti' => '#d9a593',
            'winner' => 'hoop',
        ],
        'losovani_visnovka' => [
            'name' => 'Bistro Višňovka',
            'theme' => 'theme-visnovka',
            'logo' => 'images/visnovka-logo.png',
            'tagline' => 'Místo pro malé i velké radosti 💙',
            'account' => '@bistrovisnovka',
            'fonts' => 'https://fonts.googleapis.com/css2?family=Bodoni+Moda:opsz,wght@6..96,400..700&family=Work+Sans:wght@400;500;600;700&display=swap',
            'confetti' => '#4a7fd4',
            'winner' => 'ticket',
            'ticket' => 'Šťastný los',
            'ticketFooter' => 'Kavárna · Bistro · Pekárna',
        ],
    ];

    public function __construct(
        private readonly Draw $draw,
    ) {
    }

    #[Route('/losovani', name: 'losovani', methods: ['GET', 'POST'])]
    #[Route('/losovani-visnovka', name: 'losovani_visnovka', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $result = null;
        $error = null;

        if ($request->isMethod('POST')) {
            try {
                $post = PastedComments::parse($request->request->getString('pasted'));
                $criteria = Criteria::fromRequest($request);
                // The comment count Instagram shows, to check that the transcription missed nothing.
                // Read as a string: the field is optional and getInt() rejects an empty value with a 400.
                $expected = (int) $request->request->getString('expected') ?: null;
                $result = ['post' => $post, 'criteria' => $criteria, 'expected' => $expected] + $this->draw->run($post, $criteria);
            } catch (\InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }

        $response = $this->render('losovani/index.html.twig', [
            'form' => $request->request->all(),
            'submitted' => $request->isMethod('POST'),
            'result' => $result,
            'error' => $error,
            'prompt' => PastedComments::PROMPT,
            'brand' => self::BRANDS[$request->attributes->getString('_route')],
        ]);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
