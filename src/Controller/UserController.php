<?php

namespace App\Controller;

use App\Entity\Car;
use App\Entity\Rental;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[Route('/user')]
class UserController extends AbstractController
{
    #[Route('/dashboard', name: 'user_dashboard')]
    #[IsGranted('ROLE_USER')]
    public function dashboard(EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        
        // Get user's rentals
        $activeRentals = $entityManager->getRepository(Rental::class)->count(['user' => $user, 'status' => 'active']);
        $completedRentals = $entityManager->getRepository(Rental::class)->count(['user' => $user, 'status' => 'completed']);
        
        // Calculate total spent
        $userRentals = $entityManager->getRepository(Rental::class)->findBy(['user' => $user]);
        $totalSpent = 0;
        foreach ($userRentals as $rental) {
            $totalSpent += $rental->getTotalPrice();
        }
        
        // Get recent rentals
        $recentRentals = $entityManager->getRepository(Rental::class)->findBy(['user' => $user], ['createdAt' => 'DESC'], 5);
        
        // Calculate membership days
        $membershipDays = $user->getCreatedAt()->diff(new \DateTime())->days;
        
        return $this->render('user/dashboard.html.twig', [
            'activeRentals' => $activeRentals,
            'completedRentals' => $completedRentals,
            'totalSpent' => $totalSpent,
            'recentRentals' => $recentRentals,
            'membershipDays' => $membershipDays,
        ]);
    }
    
    #[Route('/browse', name: 'user_browse')]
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
        
        return $this->render('user/browse.html.twig', [
            'cars' => $cars,
            'totalCars' => $totalCars,
            'currentPage' => $page,
            'totalPages' => $totalPages,
        ]);
    }
    
    #[Route('/car/{id}', name: 'user_car_detail')]
    public function carDetail(Car $car): Response
    {
        return $this->render('user/car_detail.html.twig', [
            'car' => $car,
        ]);
    }
    
    #[Route('/create-rental/{carId}', name: 'user_create_rental', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function createRental(int $carId, Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        
        // Check if user is verified
        if (!$user->isVerified()) {
            $this->addFlash('error', 'Your account not verified don\'t have a access to rent a car.');
            return $this->redirectToRoute('user_car_detail', ['id' => $carId]);
        }
        
        $startDate = new \DateTime($request->request->get('startDate'));
        $endDate = new \DateTime($request->request->get('endDate'));
        
        // Validate dates
        if ($startDate >= $endDate) {
            $this->addFlash('error', 'End date must be after start date.');
            return $this->redirectToRoute('user_car_detail', ['id' => $carId]);
        }
        
        // Get car
        $car = $entityManager->getRepository(Car::class)->find($carId);
        if (!$car || $car->getStatus() !== 'available') {
            $this->addFlash('error', 'Car is not available for rental.');
            return $this->redirectToRoute('user_browse');
        }
        
        // Check if car is already booked for the selected dates
        $existingRental = $entityManager->getRepository(Rental::class)->createQueryBuilder('r')
            ->where('r.car = :car')
            ->andWhere('r.status IN (:statuses)')
            ->andWhere('(r.startDate <= :endDate AND r.endDate >= :startDate)')
            ->setParameter('car', $car)
            ->setParameter('statuses', ['pending', 'active'])
            ->setParameter('startDate', $startDate)
            ->setParameter('endDate', $endDate)
            ->getQuery()
            ->getOneOrNullResult();
            
        if ($existingRental) {
            $this->addFlash('error', 'Car is already booked for the selected dates.');
            return $this->redirectToRoute('user_car_detail', ['id' => $carId]);
        }
        
        // Calculate rental days and total price
        $rentalDays = $startDate->diff($endDate)->days + 1;
        $totalPrice = $rentalDays * $car->getPricePerDay();
        
        // Create rental
        $rental = new Rental();
        $rental->setUser($user);
        $rental->setCar($car);
        $rental->setStartDate($startDate);
        $rental->setEndDate($endDate);
        $rental->setTotalPrice($totalPrice);
        $rental->setStatus('pending');
        $rental->setCreatedAt(new \DateTime());
        
        // Update car status
        $car->setStatus('rented');
        
        $entityManager->persist($rental);
        $entityManager->flush();
        
        $this->addFlash('success', 'Car rental created successfully! Please complete the payment.');
        
        return $this->redirectToRoute('user_rentals');
    }
    
    #[Route('/rent/{id}', name: 'user_rent_car')]
    #[IsGranted('ROLE_USER')]
    public function rentCar(Car $car, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        
        // Check if user is verified
        if (!$user->isVerified()) {
            $this->addFlash('error', 'Your account not verified don\'t have a access to rent a car.');
            return $this->redirectToRoute('user_car_detail', ['id' => $car->getId()]);
        }
        
        if ($car->getStatus() !== 'available') {
            $this->addFlash('error', 'This car is not available for rent.');
            return $this->redirectToRoute('user_browse');
        }
        
        // Redirect to car detail page where user can fill rental form
        return $this->redirectToRoute('user_car_detail', ['id' => $car->getId()]);
    }
    
    #[Route('/rentals', name: 'user_rentals')]
    #[IsGranted('ROLE_USER')]
    public function rentals(Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        
        $status = $request->query->get('status', '');
        
        // Build query with status filter
        $qb = $entityManager->getRepository(Rental::class)->createQueryBuilder('r')
            ->where('r.user = :user')
            ->setParameter('user', $user)
            ->orderBy('r.createdAt', 'DESC');
            
        if ($status) {
            $qb->andWhere('r.status = :status')
               ->setParameter('status', $status);
        }
        
        $rentals = $qb->getQuery()->getResult();
        
        return $this->render('user/rentals.html.twig', [
            'rentals' => $rentals,
            'currentPage' => 1,
            'totalPages' => 1,
            'currentStatus' => $status,
        ]);
    }
    
    #[Route('/rental/{id}', name: 'user_rental_detail')]
    #[IsGranted('ROLE_USER')]
    public function rentalDetail(Rental $rental): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        
        // Check if the rental belongs to the current user
        if ($rental->getUser() !== $user) {
            throw $this->createAccessDeniedException('You can only view your own rentals.');
        }
        
        return $this->render('user/rental_detail.html.twig', [
            'rental' => $rental,
        ]);
    }
    
    #[Route('/return-car/{id}', name: 'user_return_car')]
    #[IsGranted('ROLE_USER')]
    public function returnCar(Rental $rental, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        
        // Check if the rental belongs to the current user
        if ($rental->getUser() !== $user) {
            throw $this->createAccessDeniedException('You can only return your own rentals.');
        }
        
        // Check if the rental is active
        if ($rental->getStatus() !== 'active') {
            $this->addFlash('error', 'This rental is not active and cannot be returned.');
            return $this->redirectToRoute('user_rentals');
        }
        
        // Update rental status
        $rental->setStatus('completed');
        $rental->getCar()->setStatus('available');
        
        $entityManager->flush();
        
        $this->addFlash('success', 'Car returned successfully!');
        
        return $this->redirectToRoute('user_rentals');
    }
    
    #[Route('/profile', name: 'user_profile')]
    #[IsGranted('ROLE_USER')]
    public function profile(EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        
        // Get rental statistics
        $totalRentals = $entityManager->getRepository(Rental::class)->count(['user' => $user]);
        $activeRentals = $entityManager->getRepository(Rental::class)->count(['user' => $user, 'status' => 'active']);
        $completedRentals = $entityManager->getRepository(Rental::class)->count(['user' => $user, 'status' => 'completed']);
        
        // Calculate total spent
        $userRentals = $entityManager->getRepository(Rental::class)->findBy(['user' => $user]);
        $totalSpent = 0;
        foreach ($userRentals as $rental) {
            $totalSpent += $rental->getTotalPrice();
        }
        
        return $this->render('user/profile.html.twig', [
            'user' => $user,
            'totalRentals' => $totalRentals,
            'activeRentals' => $activeRentals,
            'completedRentals' => $completedRentals,
            'totalSpent' => $totalSpent,
        ]);
    }
    
    #[Route('/profile/update', name: 'user_profile_update', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function profileUpdate(Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        
        // Update user information from form
        $user->setFirstName($request->request->get('firstName'));
        $user->setLastName($request->request->get('lastName'));
        $user->setPhoneNumber($request->request->get('phoneNumber'));
        $user->setAddress($request->request->get('address'));
        $user->setCity($request->request->get('city'));
        $user->setZipCode($request->request->get('zipCode'));
        $user->setCountry($request->request->get('country'));
        $user->setDriverLicenseNumber($request->request->get('driverLicenseNumber'));
        
        // Handle date of birth
        if ($request->request->get('dateOfBirth')) {
            $dateOfBirth = new \DateTime($request->request->get('dateOfBirth'));
            $user->setDateOfBirth($dateOfBirth);
        }
        
        $entityManager->flush();
        
        $this->addFlash('success', 'Profile updated successfully!');
        
        return $this->redirectToRoute('user_profile');
    }
    
    #[Route('/change-password', name: 'user_change_password')]
    #[IsGranted('ROLE_USER')]
    public function changePassword(Request $request, UserPasswordHasherInterface $passwordHasher, EntityManagerInterface $entityManager): Response
    {
        if ($request->isMethod('POST')) {
            $currentPassword = $request->request->get('currentPassword');
            $newPassword = $request->request->get('newPassword');
            $confirmPassword = $request->request->get('confirmPassword');
            
            /** @var User $user */
            $user = $this->getUser();
            
            // Verify current password
            if (!$passwordHasher->isPasswordValid($user, $currentPassword)) {
                $this->addFlash('error', 'Current password is incorrect.');
                return $this->redirectToRoute('user_change_password');
            }
            
            // Check if new passwords match
            if ($newPassword !== $confirmPassword) {
                $this->addFlash('error', 'New passwords do not match.');
                return $this->redirectToRoute('user_change_password');
            }
            
            // Validate new password length
            if (strlen($newPassword) < 6) {
                $this->addFlash('error', 'New password must be at least 6 characters long.');
                return $this->redirectToRoute('user_change_password');
            }
            
            // Update password
            $hashedPassword = $passwordHasher->hashPassword($user, $newPassword);
            $user->setPassword($hashedPassword);
            
            $entityManager->flush();
            
            $this->addFlash('success', 'Password changed successfully!');
            
            return $this->redirectToRoute('user_profile');
        }
        
        return $this->render('user/change_password.html.twig');
    }
    
    #[Route('/delete-account', name: 'user_delete_account', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function deleteAccount(Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        
        // CSRF protection
        if (!$this->isCsrfTokenValid('delete_account', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        
        // Check if user has active rentals
        $activeRentals = $entityManager->getRepository(Rental::class)->count(['user' => $user, 'status' => 'active']);
        if ($activeRentals > 0) {
            $this->addFlash('error', 'You cannot delete your account while you have active rentals. Please return all rented cars first.');
            return $this->redirectToRoute('user_profile');
        }
        
        // Logout user by invalidating session
        $request->getSession()->invalidate();
        
        // Delete user (cascade will handle related rentals)
        $entityManager->remove($user);
        $entityManager->flush();
        
        $this->addFlash('success', 'Your account has been deleted successfully.');
        
        return $this->redirectToRoute('app_login');
    }
}
