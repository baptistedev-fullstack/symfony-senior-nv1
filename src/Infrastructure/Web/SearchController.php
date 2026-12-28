<?php

namespace App\Infrastructure\Web;

use App\Application\SearchAvailability;
use App\Domain\Refusal\ArrivalInPast;
use App\Domain\Refusal\ArrivalTooFar;
use App\Domain\Refusal\DepartureNotAfterArrival;
use App\Domain\Refusal\NoGuest;
use App\Domain\Refusal\Refusal;
use App\Domain\Refusal\StayTooLong;
use App\Infrastructure\RefusalMessages;
use App\Infrastructure\Web\Form\SearchType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SearchController extends AbstractController
{
    public function __construct(
        private readonly SearchAvailability $search,
        private readonly FormFactoryInterface $forms,
    ) {
    }

    #[Route('/', name: 'app_search', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        // Sans nom de formulaire, l'adresse reste lisible : ?arrivee=…&depart=…&personnes=…
        $form = $this->forms->createNamed('', SearchType::class, ['personnes' => 1]);
        $form->handleRequest($request);

        $offers = null;
        $query = [];
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{arrivee: \DateTimeImmutable, depart: \DateTimeImmutable, personnes: int} $stay */
            $stay = $form->getData();
            $query = SearchType::query($stay);

            try {
                $offers = ($this->search)($stay['arrivee'], $stay['depart'], $stay['personnes']);
            } catch (Refusal $refusal) {
                // Au plus près du champ à corriger, pour que le message lui soit relié.
                $field = match ($refusal::class) {
                    ArrivalInPast::class, ArrivalTooFar::class => $form->get('arrivee'),
                    DepartureNotAfterArrival::class, StayTooLong::class => $form->get('depart'),
                    NoGuest::class => $form->get('personnes'),
                    default => $form,
                };
                $field->addError(new FormError(RefusalMessages::for($refusal)));
            }
        }

        // render() répond 422 quand le formulaire a une erreur.
        return $this->render('search.html.twig', ['form' => $form, 'offers' => $offers, 'query' => $query]);
    }
}
