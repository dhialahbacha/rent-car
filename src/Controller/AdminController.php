<?php

namespace App\Controller;

use App\Entity\User;
use App\Entity\Car;
use App\Entity\Rental;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EntityType;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[Route('/admin')]
class AdminController extends AbstractController
{
    #[Route('/dashboard', name: 'admin_dashboard')]
    #[IsGranted('ROLE_ADMIN')]
    public function dashboard(EntityManagerInterface $entityManager): Response
    {
        // Get statistics
        $totalCars = $entityManager->getRepository(Car::class)->count([]);
        $totalUsers = $entityManager->getRepository(User::class)->count([]);
        $activeRentals = $entityManager->getRepository(Rental::class)->count(['status' => 'active']);
        $pendingRentals = $entityManager->getRepository(Rental::class)->count(['status' => 'pending']);
        $completedRentals = $entityManager->getRepository(Rental::class)->count(['status' => 'completed']);
        
        // Get available and rented cars
        $availableCars = $entityManager->getRepository(Car::class)->count(['status' => 'available']);
        $rentedCars = $entityManager->getRepository(Car::class)->count(['status' => 'rented']);
        
        // Get active and inactive users
        $activeUsers = $entityManager->getRepository(User::class)->count(['isActive' => true]);
        $inactiveUsers = $entityManager->getRepository(User::class)->count(['isActive' => false]);
        
        // Calculate revenue (simplified - sum of completed rentals)
        $completedRentalsData = $entityManager->getRepository(Rental::class)->findBy(['status' => 'completed']);
        $totalRevenue = 0;
        foreach ($completedRentalsData as $rental) {
            $totalRevenue += $rental->getTotalPrice();
        }
        
        // Get recent rentals
        $recentRentals = $entityManager->getRepository(Rental::class)->findBy([], ['createdAt' => 'DESC'], 5);
        
        // Get recent users
        $recentUsers = $entityManager->getRepository(User::class)->findBy([], ['createdAt' => 'DESC'], 5);
        
        return $this->render('admin/dashboard.html.twig', [
            'totalCars' => $totalCars,
            'totalUsers' => $totalUsers,
            'activeRentals' => $activeRentals,
            'pendingRentals' => $pendingRentals,
            'completedRentals' => $completedRentals,
            'availableCars' => $availableCars,
            'rentedCars' => $rentedCars,
            'activeUsers' => $activeUsers,
            'inactiveUsers' => $inactiveUsers,
            'totalRevenue' => $totalRevenue,
            'revenueGrowth' => 12, // Placeholder
            'recentRentals' => $recentRentals,
            'recentUsers' => $recentUsers,
        ]);
    }
    
    #[Route('/cars', name: 'admin_cars')]
    #[IsGranted('ROLE_ADMIN')]
    public function cars(EntityManagerInterface $entityManager, Request $request): Response
    {
        $cars = $entityManager->getRepository(Car::class)->findAll();
        
        return $this->render('admin/cars.html.twig', [
            'cars' => $cars,
            'currentPage' => 1,
            'totalPages' => 1,
        ]);
    }
    
    #[Route('/cars/new', name: 'admin_car_new')]
    #[IsGranted('ROLE_ADMIN')]
    public function newCar(Request $request, EntityManagerInterface $entityManager): Response
    {
        $car = new Car();
        
        // Handle manual form submission
        if ($request->isMethod('POST')) {
            // Set car data from form
            $car->setName($request->request->get('name'));
            $car->setBrand($request->request->get('brand'));
            $car->setModel($request->request->get('model'));
            $car->setCategory($request->request->get('category'));
            $car->setDescription($request->request->get('description'));
            $car->setPricePerDay($request->request->get('pricePerDay'));
            $car->setSeats($request->request->get('seats'));
            $car->setFuelType($request->request->get('fuelType'));
            $car->setTransmission($request->request->get('transmission'));
            $car->setYear($request->request->get('year'));
            $car->setColor($request->request->get('color'));
            $car->setStatus($request->request->get('status'));
            
            // Handle file upload
            $uploadedFile = $request->files->get('image');
            if ($uploadedFile) {
                $originalFilename = pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeFilename = preg_replace('/[^a-zA-Z0-9_-]/', '_', $originalFilename);
                $newFilename = $safeFilename.'-'.uniqid().'.'.$uploadedFile->guessExtension();

                try {
                    // Create uploads directory if it doesn't exist
                    $uploadsDir = $this->getParameter('kernel.project_dir').'/public/uploads/cars';
                    if (!is_dir($uploadsDir)) {
                        mkdir($uploadsDir, 0777, true);
                    }

                    $uploadedFile->move($uploadsDir, $newFilename);
                    $car->setImage($newFilename);
                } catch (\Exception $e) {
                    // If upload fails, continue without changing the image
                    // You could add a flash message here if needed
                }
            }

            $entityManager->persist($car);
            $entityManager->flush();

            return $this->redirectToRoute('admin_cars');
        }

        try {
            return $this->render('admin/car_form.html.twig', [
                'car' => $car,
            ]);
        } catch (\Exception $e) {
            return new Response('Error rendering form: ' . $e->getMessage());
        }
    }
    
    #[Route('/cars/{id}/edit', name: 'admin_car_edit')]
    #[IsGranted('ROLE_ADMIN')]
    public function editCar(Request $request, Car $car, EntityManagerInterface $entityManager): Response
    {
        // Handle manual form submission
        if ($request->isMethod('POST')) {
            // Update car data from form
            $car->setName($request->request->get('name'));
            $car->setBrand($request->request->get('brand'));
            $car->setModel($request->request->get('model'));
            $car->setCategory($request->request->get('category'));
            $car->setDescription($request->request->get('description'));
            $car->setPricePerDay($request->request->get('pricePerDay'));
            $car->setSeats($request->request->get('seats'));
            $car->setFuelType($request->request->get('fuelType'));
            $car->setTransmission($request->request->get('transmission'));
            $car->setYear($request->request->get('year'));
            $car->setColor($request->request->get('color'));
            $car->setStatus($request->request->get('status'));
            
            // Handle file upload
            $uploadedFile = $request->files->get('image');
            if ($uploadedFile) {
                $originalFilename = pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeFilename = preg_replace('/[^a-zA-Z0-9_-]/', '_', $originalFilename);
                $newFilename = $safeFilename.'-'.uniqid().'.'.$uploadedFile->guessExtension();

                try {
                    // Create uploads directory if it doesn't exist
                    $uploadsDir = $this->getParameter('kernel.project_dir').'/public/uploads/cars';
                    if (!is_dir($uploadsDir)) {
                        mkdir($uploadsDir, 0777, true);
                    }

                    $uploadedFile->move($uploadsDir, $newFilename);
                    $car->setImage($newFilename);
                } catch (\Exception $e) {
                    // If upload fails, continue without changing the image
                    // You could add a flash message here if needed
                }
            }

            $entityManager->flush();

            return $this->redirectToRoute('admin_cars');
        }

        
        try {
            return $this->render('admin/car_form.html.twig', [
                'car' => $car,
            ]);
        } catch (\Exception $e) {
            return new Response('Template rendering error: ' . $e->getMessage() . '<br>File: ' . $e->getFile() . '<br>Line: ' . $e->getLine());
        }
    }
    
    #[Route('/cars/{id}', name: 'admin_car_show')]
    #[IsGranted('ROLE_ADMIN')]
    public function showCar(Car $car): Response
    {
        return $this->render('admin/car_show.html.twig', [
            'car' => $car,
        ]);
    }
    
    #[Route('/cars/{id}/delete', name: 'admin_car_delete', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function deleteCar(Request $request, Car $car, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$car->getId(), $request->request->get('_token'))) {
            $entityManager->remove($car);
            $entityManager->flush();
        }

        return $this->redirectToRoute('admin_cars');
    }
    
    #[Route('/users', name: 'admin_users')]
    #[IsGranted('ROLE_ADMIN')]
    public function users(EntityManagerInterface $entityManager): Response
    {
        $users = $entityManager->getRepository(User::class)->findAll();
        
        return $this->render('admin/users.html.twig', [
            'users' => $users,
            'currentPage' => 1,
            'totalPages' => 1,
        ]);
    }
    
    #[Route('/users/new', name: 'admin_user_new')]
    #[IsGranted('ROLE_ADMIN')]
    public function newUser(Request $request, UserPasswordHasherInterface $passwordHasher, EntityManagerInterface $entityManager): Response
    {
        $user = new User();
        $form = $this->createFormBuilder($user)
            ->add('email', EmailType::class)
            ->add('firstName', TextType::class, ['required' => false])
            ->add('lastName', TextType::class, ['required' => false])
            ->add('phoneNumber', TextType::class, ['required' => false])
            ->add('address', TextType::class, ['required' => false])
            ->add('city', TextType::class, ['required' => false])
            ->add('zipCode', TextType::class, ['required' => false])
            ->add('country', TextType::class, ['required' => false])
            ->add('driverLicenseNumber', TextType::class, ['required' => false])
            ->add('dateOfBirth', DateType::class, ['widget' => 'single_text', 'required' => false])
            ->add('roles', ChoiceType::class, [
                'choices' => [
                    'Admin' => 'ROLE_ADMIN',
                    'User' => 'ROLE_USER',
                    'Viewer' => 'ROLE_VIEWER',
                ],
                'multiple' => true,
                'expanded' => true,
            ])
            ->add('isVerified', CheckboxType::class, ['required' => false])
            ->add('isActive', CheckboxType::class, ['required' => false])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Set a default password for new users
            $user->setPassword($passwordHasher->hashPassword($user, 'password123'));
            $user->setCreatedAt(new \DateTime());
            
            $entityManager->persist($user);
            $entityManager->flush();

            return $this->redirectToRoute('admin_users');
        }

        return $this->render('admin/user_form.html.twig', [
            'user' => $user,
            'form' => $form->createView(),
        ]);
    }
    
    #[Route('/users/{id}/edit', name: 'admin_user_edit')]
    #[IsGranted('ROLE_ADMIN')]
    public function editUser(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        // Permission checks based on user status
        if (!$user->isActive()) {
            $this->addFlash('error', 'Cannot edit inactive users. Please activate the user first.');
            return $this->redirectToRoute('admin_users');
        }
        
        if (!$user->isVerified()) {
            $this->addFlash('warning', 'User is not verified. Some actions may be restricted.');
        }

        // Handle manual form submission
        if ($request->isMethod('POST')) {
            // Update user data from form
            $user->setEmail($request->request->get('email'));
            $user->setFirstName($request->request->get('firstName'));
            $user->setLastName($request->request->get('lastName'));
            $user->setPhoneNumber($request->request->get('phone'));
            
            // Handle date of birth
            $dateOfBirth = $request->request->get('dateOfBirth');
            if ($dateOfBirth) {
                $user->setDateOfBirth(new \DateTime($dateOfBirth));
            }
            
            // Set active status
            $status = $request->request->get('status');
            $user->setIsActive($status === '1');
            
            // Set role
            $role = $request->request->get('role');
            $user->setRoles([$role ?: 'ROLE_USER']);
            
            // Set verification status
            $isVerified = $request->request->get('isVerified');
            $user->setIsVerified($isVerified === '1');
            
            // Address information
            $user->setAddress($request->request->get('addressStreet'));
            $user->setCity($request->request->get('addressCity'));
            // Note: addressState is not stored in User entity
            $user->setZipCode($request->request->get('addressPostalCode'));
            $user->setCountry($request->request->get('addressCountry'));
            
            // Driver license information
            $user->setDriverLicenseNumber($request->request->get('driverLicenseNumber'));

            $entityManager->flush();

            return $this->redirectToRoute('admin_users');
        }

        return $this->render('admin/user_form.html.twig', [
            'user' => $user,
        ]);
    }
    
    #[Route('/users/{id}', name: 'admin_user_show')]
    #[IsGranted('ROLE_ADMIN')]
    public function showUser(User $user): Response
    {
        // Permission checks based on user status
        if (!$user->isActive()) {
            $this->addFlash('error', 'Cannot view inactive users. Please activate the user first.');
            return $this->redirectToRoute('admin_users');
        }
        
        if (!$user->isVerified()) {
            $this->addFlash('warning', 'User is not verified. Some information may be restricted.');
        }

        return $this->render('admin/user_show.html.twig', [
            'user' => $user,
        ]);
    }
    
    #[Route('/users/{id}/delete', name: 'admin_user_delete', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function deleteUser(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        // Permission checks based on user status
        if (!$user->isActive()) {
            $this->addFlash('error', 'Cannot delete inactive users. Please activate the user first.');
            return $this->redirectToRoute('admin_users');
        }
        
        if (!$user->isVerified()) {
            $this->addFlash('warning', 'User is not verified. Deletion requires additional confirmation.');
        }
        
        // Prevent deletion of admin user
        if ($user->getEmail() === 'admin@rentcar.com') {
            $this->addFlash('error', 'Cannot delete the main admin user.');
            return $this->redirectToRoute('admin_users');
        }

        if ($this->isCsrfTokenValid('delete'.$user->getId(), $request->request->get('_token'))) {
            $entityManager->remove($user);
            $entityManager->flush();
            $this->addFlash('success', 'User deleted successfully.');
        }

        return $this->redirectToRoute('admin_users');
    }
    
    #[Route('/users/{id}/toggle-status', name: 'admin_user_toggle_status', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function toggleUserStatus(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        // Prevent toggling admin user status
        if ($user->getEmail() === 'admin@rentcar.com') {
            $this->addFlash('error', 'Cannot change the main admin user status.');
            return $this->redirectToRoute('admin_users');
        }
        
        $user->setIsActive(!$user->isActive());
        $entityManager->flush();
        
        $status = $user->isActive() ? 'activated' : 'deactivated';
        $this->addFlash('success', "User {$user->getEmail()} has been {$status}.");
        
        return $this->redirectToRoute('admin_users');
    }
    
    #[Route('/users/{id}/toggle-verification', name: 'admin_user_toggle_verification', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function toggleUserVerification(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        // Prevent toggling admin user verification
        if ($user->getEmail() === 'admin@rentcar.com') {
            $this->addFlash('error', 'Cannot change the main admin user verification status.');
            return $this->redirectToRoute('admin_users');
        }
        
        $user->setIsVerified(!$user->isVerified());
        $entityManager->flush();
        
        $status = $user->isVerified() ? 'verified' : 'unverified';
        $this->addFlash('success', "User {$user->getEmail()} has been {$status}.");
        
        return $this->redirectToRoute('admin_users');
    }
    
    #[Route('/rentals', name: 'admin_rentals')]
    #[IsGranted('ROLE_ADMIN')]
    public function rentals(EntityManagerInterface $entityManager): Response
    {
        $rentals = $entityManager->getRepository(Rental::class)->findAll();
        
        return $this->render('admin/rentals.html.twig', [
            'rentals' => $rentals,
            'currentPage' => 1,
            'totalPages' => 1,
        ]);
    }
    
    #[Route('/rentals/new', name: 'admin_rental_new')]
    #[IsGranted('ROLE_ADMIN')]
    public function newRental(Request $request, EntityManagerInterface $entityManager): Response
    {
        $rental = new Rental();
        $form = $this->createFormBuilder($rental)
            ->add('user', EntityType::class, [
                'class' => User::class,
                'choice_label' => 'email',
                'placeholder' => 'Select a user',
            ])
            ->add('car', EntityType::class, [
                'class' => Car::class,
                'choice_label' => 'name',
                'placeholder' => 'Select a car',
            ])
            ->add('startDate', DateType::class, ['widget' => 'single_text'])
            ->add('endDate', DateType::class, ['widget' => 'single_text'])
            ->add('totalPrice', NumberType::class)
            ->add('status', ChoiceType::class, [
                'choices' => [
                    'Pending' => 'pending',
                    'Active' => 'active',
                    'Completed' => 'completed',
                    'Cancelled' => 'cancelled',
                ],
            ])
            ->add('notes', TextareaType::class, ['required' => false])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $rental->setCreatedAt(new \DateTime());
            $entityManager->persist($rental);
            $entityManager->flush();

            return $this->redirectToRoute('admin_rentals');
        }

        return $this->render('admin/rental_form.html.twig', [
            'rental' => $rental,
            'form' => $form->createView(),
        ]);
    }
    
    #[Route('/rentals/{id}/edit', name: 'admin_rental_edit')]
    #[IsGranted('ROLE_ADMIN')]
    public function editRental(Request $request, Rental $rental, EntityManagerInterface $entityManager): Response
    {
        // Get users and cars for choices
        $users = $entityManager->getRepository(User::class)->findAll();
        $cars = $entityManager->getRepository(Car::class)->findAll();
        
        $userChoices = [];
        foreach ($users as $user) {
            $userChoices[$user->getEmail()] = $user;
        }
        
        $carChoices = [];
        foreach ($cars as $car) {
            $carChoices[$car->getName()] = $car;
        }
        
        $form = $this->createFormBuilder($rental)
            ->add('user', ChoiceType::class, [
                'choices' => $userChoices,
                'placeholder' => 'Select a user',
            ])
            ->add('car', ChoiceType::class, [
                'choices' => $carChoices,
                'placeholder' => 'Select a car',
            ])
            ->add('startDate', DateType::class, ['widget' => 'single_text'])
            ->add('endDate', DateType::class, ['widget' => 'single_text'])
            ->add('totalPrice', NumberType::class)
            ->add('status', ChoiceType::class, [
                'choices' => [
                    'Pending' => 'pending',
                    'Active' => 'active',
                    'Completed' => 'completed',
                    'Cancelled' => 'cancelled',
                ],
            ])
            ->add('notes', TextareaType::class, ['required' => false])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('admin_rentals');
        }

        return $this->render('admin/rental_form.html.twig', [
            'rental' => $rental,
            'form' => $form->createView(),
        ]);
    }
    
    #[Route('/rentals/{id}', name: 'admin_rental_show')]
    #[IsGranted('ROLE_ADMIN')]
    public function showRental(Rental $rental): Response
    {
        return $this->render('admin/rental_show.html.twig', [
            'rental' => $rental,
        ]);
    }
    
    #[Route('/rentals/{id}/cancel', name: 'admin_rental_cancel', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function cancelRental(Request $request, Rental $rental, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('cancel'.$rental->getId(), $request->request->get('_token'))) {
            $rental->setStatus('cancelled');
            $entityManager->flush();
        }

        return $this->redirectToRoute('admin_rentals');
    }
}
