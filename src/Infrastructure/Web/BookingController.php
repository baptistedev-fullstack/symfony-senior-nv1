<?php

namespace App\Infrastructure\Web;

use App\Application\BookingRequest;
use App\Application\BookRoom;
use App\Application\CancelBooking;
use App\Application\QuoteStay;
use App\Application\Refusal\BookingNotFound;
use App\Application\Refusal\NoRoomLeft;
use App\Application\Refusal\UnknownCategory;
use App\Application\ViewBooking;
use App\Domain\Booking;
use App\Domain\Refusal\InvalidGuestName;
use App\Domain\Refusal\Refusal;
use App\Infrastructure\Formats;
use App\Infrastructure\RefusalMessages;
use App\Infrastructure\Web\Form\BookingType;
use App\Infrastructure\Web\Form\SearchType;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

final class BookingController extends AbstractController
{
    public function __construct(
        private readonly QuoteStay $quote,
        private readonly BookRoom $bookRoom,
        private readonly ViewBooking $viewBooking,
        private readonly CancelBooking $cancelBooking,
        private readonly FormFactoryInterface $forms,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/reserver/{category}', name: 'app_book', requirements: ['category' => Formats::CATEGORY_CODE], methods: ['GET', 'POST'])]
    #[RateLimit('booking_creation', key: self::clientAddress(...), methods: ['POST'])]
    public function book(Request $request, string $category): Response
    {
        $stayForm = $this->forms->createNamed('', SearchType::class, ['personnes' => 1], ['action' => $this->generateUrl('app_search')]);
        // Le séjour est dans l'adresse, pour l'affichage comme pour l'envoi.
        $stayForm->submit($request->query->all());
        if (!$stayForm->isValid()) {
            return $this->page('book.html.twig', ['stayForm' => $stayForm], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        /** @var array{arrivee: \DateTimeImmutable, depart: \DateTimeImmutable, personnes: int} $stay */
        $stay = $stayForm->getData();

        $form = $this->forms->createNamed('reservation', BookingType::class);
        $form->handleRequest($request);
        $refusal = null;
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                /** @var array{nom: string} $data */
                $data = $form->getData();
                $booking = ($this->bookRoom)(new BookingRequest($stay['arrivee'], $stay['depart'], $category, $stay['personnes'], $data['nom']));

                return $this->redirectToBooking($booking->reference);
            } catch (InvalidGuestName $invalidName) {
                $form->get('nom')->addError(new FormError(RefusalMessages::for($invalidName)));
            } catch (Refusal $caught) {
                $refusal = $caught;
            }
        }

        $offer = null;
        try {
            $offer = ($this->quote)($category, $stay['arrivee'], $stay['depart'], $stay['personnes']);
        } catch (Refusal $caught) {
            $refusal ??= $caught;
        }
        if ($refusal instanceof UnknownCategory) {
            throw $this->createNotFoundException(previous: $refusal);
        }

        $status = match (true) {
            $refusal instanceof NoRoomLeft => Response::HTTP_CONFLICT,
            null !== $refusal || ($form->isSubmitted() && !$form->isValid()) => Response::HTTP_UNPROCESSABLE_ENTITY,
            default => Response::HTTP_OK,
        };

        return $this->page('book.html.twig', [
            'form' => $form,
            'offer' => $offer,
            'stay' => $stay,
            'query' => SearchType::query($stay),
            'error' => null === $refusal ? null : RefusalMessages::for($refusal),
        ], $status);
    }

    #[Route('/reservations/{reference}', name: 'app_booking', requirements: ['reference' => '[0-9A-Za-z-]{1,32}'], methods: ['GET'])]
    public function view(string $reference): Response
    {
        return $this->bookingPage($this->find($reference));
    }

    #[Route('/reservations/{reference}/annuler', name: 'app_booking_cancel', requirements: ['reference' => '[0-9A-Za-z-]{1,32}'], methods: ['POST'])]
    public function cancel(Request $request, string $reference): Response
    {
        $booking = $this->find($reference);
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            return $this->bookingPage($booking, 'Demande refusée : rechargez la page, puis recommencez.');
        }

        try {
            ($this->cancelBooking)($booking->reference);
        } catch (Refusal $refusal) {
            // Relue : une annulation arrivée entre-temps doit se voir.
            return $this->bookingPage($this->find($reference), RefusalMessages::for($refusal));
        }

        return $this->redirectToBooking($booking->reference);
    }

    // Appelée par #[RateLimit] ci-dessus, ce que PHPStan ne voit pas. Sans clé, chaque page aurait son compte.
    // @phpstan-ignore method.unused
    private static function clientAddress(mixed $arguments, Request $request): string
    {
        $address = (string) $request->getClientIp();
        $bytes = filter_var($address, \FILTER_VALIDATE_IP) ? (string) inet_pton($address) : '';
        if (16 !== \strlen($bytes)) {
            return $address;
        }
        // ::ffff:a.b.c.d est une IPv4 : regroupée par /64, toutes les IPv4 partageraient un compte.
        if (str_starts_with($bytes, str_repeat("\0", 10)."\xff\xff")) {
            return (string) inet_ntop(substr($bytes, 12));
        }

        // Une personne dispose souvent d'un /64 entier, et pourrait changer d'adresse à chaque envoi.
        return (string) inet_ntop(substr($bytes, 0, 8).str_repeat("\0", 8));
    }

    private function find(string $reference): Booking
    {
        try {
            return ($this->viewBooking)(Formats::parseReference($reference));
        } catch (BookingNotFound $notFound) {
            throw $this->createNotFoundException(previous: $notFound);
        }
    }

    private function redirectToBooking(string $reference): Response
    {
        return $this->redirectToRoute('app_booking', ['reference' => Formats::reference($reference)], Response::HTTP_SEE_OTHER);
    }

    private function bookingPage(Booking $booking, ?string $error = null): Response
    {
        return $this->page('booking.html.twig', [
            'booking' => $booking,
            'reference' => Formats::reference($booking->reference),
            'tooLateToCancel' => $booking->isTooLateToCancel($this->clock->now()),
            'error' => $error,
        ], null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * Une page de réservation n'est ni indexée ni gardée en cache : elle porte un nom.
     *
     * @param array<string, mixed> $parameters
     */
    private function page(string $template, array $parameters, int $status): Response
    {
        $response = new Response(status: $status);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $this->render($template, $parameters, $response);
    }
}
