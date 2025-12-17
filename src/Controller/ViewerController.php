<?php

namespace App\Controller;

use App\Entity\Car;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/viewer')]
class ViewerController extends AbstractController
{
    #[Route('/browse', name: 'viewer_browse')]
    public function browse(Request $request, EntityManagerInterface $entityManager): Response
    {
        $carRepository = $entityManager->getRepository(Car::class);
        
        // Get filter parameters
        $search = $request->query->get('search', '');
        $category = $request->query->get('category', '');
        $minPrice = $request->query->get('minPrice', '');
        $maxPrice = $request->query->get('maxPrice', '');
        $available = $request->query->get('available', false);
        $page = $request->query->get('page', 1);
        $limit = 12;
        
        // Build query
        $qb = $carRepository->createQueryBuilder('c');
        
        if ($search) {
            $qb->andWhere($qb->expr()->orX(
                $qb->expr()->like('c.name', ':search'),
                $qb->expr()->like('c.brand', ':search'),
                $qb->expr()->like('c.model', ':search')
            ))->setParameter('search', '%' . $search . '%');
        }
        
        if ($category) {
            $qb->andWhere('c.category = :category')->setParameter('category', $category);
        }
        
        if ($minPrice) {
            $qb->andWhere('c.pricePerDay >= :minPrice')->setParameter('minPrice', $minPrice);
        }
        
        if ($maxPrice) {
            $qb->andWhere('c.pricePerDay <= :maxPrice')->setParameter('maxPrice', $maxPrice);
        }
        
        if ($available) {
            $qb->andWhere('c.status = :status')->setParameter('status', 'available');
        }
        
        // Get total count for pagination
        $totalCars = count($qb->getQuery()->getResult());
        $totalPages = ceil($totalCars / $limit);
        
        // Get paginated results
        $qb->setFirstResult(($page - 1) * $limit)->setMaxResults($limit);
        $cars = $qb->getQuery()->getResult();
        
        return $this->render('viewer/browse.html.twig', [
            'cars' => $cars,
            'totalCars' => $totalCars,
            'currentPage' => $page,
            'totalPages' => $totalPages,
        ]);
    }
    
    #[Route('/car/{id}', name: 'viewer_car_detail')]
    public function carDetail(Car $car): Response
    {
        return $this->render('viewer/car_detail.html.twig', [
            'car' => $car,
        ]);
    }
}
