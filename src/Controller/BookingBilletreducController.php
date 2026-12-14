<?php

namespace App\Controller;

use App\Entity\Show;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class BookingBilletreducController extends AbstractController
{
    #[Route('/booking/billetreduc/{id}', name: 'app_booking_billetreduc')]
    #[IsGranted('ROLE_INSIGHT_SHOW_VIEW', subject: 'show')]
    public function viewBilletreducBookingCount(Show $show): Response
    {
        $snapshot = $show->getBookingAvailabilitySnapshot();
        if (null === $snapshot) {
            throw $this->createNotFoundException();
        }

        return $this->render('front/booking_billetreduc/view_billetreduc_booking_count.html.twig', [
            'snapshot' => $snapshot,
            'show' => $show,
        ]);
    }
}
