<?php

namespace App\Controller;

use App\Entity\Car;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class MainController extends AbstractController
{
    #[Route('/', name: 'app_homepage')]
    public function homepage(EntityManagerInterface $entityManager): Response
    {
        // Redirect authenticated users to their respective dashboards
        if ($this->getUser()) {
            $user = $this->getUser();
            
            if (in_array('ROLE_ADMIN', $user->getRoles())) {
                return $this->redirectToRoute('admin_dashboard');
            } else {
                return $this->redirectToRoute('user_dashboard');
            }
        }
        
        // Show public dashboard for unauthenticated viewers
        $totalCars = $entityManager->getRepository(Car::class)->count(['status' => 'available']);
        $totalRentals = $entityManager->getRepository(\App\Entity\Rental::class)->count(['status' => 'active']);
        
        // Get featured cars (available cars, limited to 6)
        $featuredCars = $entityManager->getRepository(Car::class)->findBy(
            ['status' => 'available'], 
            ['id' => 'DESC'], 
            6
        );
        
        return $this->render('public/dashboard.html.twig', [
            'totalCars' => $totalCars,
            'activeRentals' => $totalRentals,
            'featuredCars' => $featuredCars,
        ]);
    }
}
