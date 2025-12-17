<?php

namespace App\DataFixtures;

use App\Entity\User;
use App\Entity\Car;
use App\Entity\Rental;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    private UserPasswordHasherInterface $passwordHasher;

    public function __construct(UserPasswordHasherInterface $passwordHasher)
    {
        $this->passwordHasher = $passwordHasher;
    }

    public function load(ObjectManager $manager): void
    {
        // Create admin user
        $admin = new User();
        $admin->setEmail('admin@rentcar.com');
        $admin->setFirstName('Admin');
        $admin->setLastName('User');
        $admin->setPassword($this->passwordHasher->hashPassword($admin, 'admin123'));
        $admin->setRoles(['ROLE_ADMIN']);
        $admin->setIsVerified(true);
        $admin->setIsActive(true);
        $admin->setCreatedAt(new \DateTime());
        $manager->persist($admin);

        // Create regular user
        $user = new User();
        $user->setEmail('john.doe@example.com');
        $user->setFirstName('John');
        $user->setLastName('Doe');
        $user->setPassword($this->passwordHasher->hashPassword($user, 'user123'));
        $user->setRoles(['ROLE_USER']);
        $user->setPhoneNumber('+1 555-0123');
        $user->setAddress('123 Main St');
        $user->setCity('New York');
        $user->setZipCode('10001');
        $user->setCountry('USA');
        $user->setDriverLicenseNumber('DL123456789');
        $user->setDateOfBirth(new \DateTime('1990-01-15'));
        $user->setIsVerified(true);
        $user->setIsActive(true);
        $user->setCreatedAt(new \DateTime());
        $manager->persist($user);

        // Create viewer user
        $viewer = new User();
        $viewer->setEmail('viewer@example.com');
        $viewer->setFirstName('Viewer');
        $viewer->setLastName('User');
        $viewer->setPassword($this->passwordHasher->hashPassword($viewer, 'viewer123'));
        $viewer->setRoles(['ROLE_VIEWER']);
        $viewer->setIsVerified(true);
        $viewer->setIsActive(true);
        $viewer->setCreatedAt(new \DateTime());
        $manager->persist($viewer);

        // Create sample cars
        $cars = [
            [
                'name' => 'Toyota Camry',
                'brand' => 'Toyota',
                'model' => 'Camry',
                'category' => 'sedan',
                'description' => 'Comfortable and reliable sedan perfect for city driving.',
                'pricePerDay' => 45.00,
                'seats' => 5,
                'fuelType' => 'gasoline',
                'transmission' => 'automatic',
                'year' => 2023,
                'color' => 'Silver',
                'status' => 'available'
            ],
            [
                'name' => 'Honda CR-V',
                'brand' => 'Honda',
                'model' => 'CR-V',
                'category' => 'suv',
                'description' => 'Spacious SUV perfect for family trips and adventures.',
                'pricePerDay' => 65.00,
                'seats' => 7,
                'fuelType' => 'gasoline',
                'transmission' => 'automatic',
                'year' => 2023,
                'color' => 'Blue',
                'status' => 'available'
            ],
            [
                'name' => 'Tesla Model 3',
                'brand' => 'Tesla',
                'model' => 'Model 3',
                'category' => 'electric',
                'description' => 'Modern electric car with advanced technology and zero emissions.',
                'pricePerDay' => 85.00,
                'seats' => 5,
                'fuelType' => 'electric',
                'transmission' => 'automatic',
                'year' => 2023,
                'color' => 'White',
                'status' => 'available'
            ],
            [
                'name' => 'BMW 3 Series',
                'brand' => 'BMW',
                'model' => '320i',
                'category' => 'luxury',
                'description' => 'Luxury sedan with premium features and excellent performance.',
                'pricePerDay' => 120.00,
                'seats' => 5,
                'fuelType' => 'gasoline',
                'transmission' => 'automatic',
                'year' => 2023,
                'color' => 'Black',
                'status' => 'available'
            ],
            [
                'name' => 'Ford Mustang',
                'brand' => 'Ford',
                'model' => 'Mustang',
                'category' => 'sports',
                'description' => 'Powerful sports car for thrilling driving experiences.',
                'pricePerDay' => 150.00,
                'seats' => 4,
                'fuelType' => 'gasoline',
                'transmission' => 'manual',
                'year' => 2023,
                'color' => 'Red',
                'status' => 'available'
            ],
            [
                'name' => 'Nissan Sentra',
                'brand' => 'Nissan',
                'model' => 'Sentra',
                'category' => 'economy',
                'description' => 'Affordable and fuel-efficient car for budget-conscious renters.',
                'pricePerDay' => 35.00,
                'seats' => 5,
                'fuelType' => 'gasoline',
                'transmission' => 'automatic',
                'year' => 2022,
                'color' => 'Gray',
                'status' => 'available'
            ]
        ];

        $carEntities = [];
        foreach ($cars as $carData) {
            $car = new Car();
            $car->setName($carData['name']);
            $car->setBrand($carData['brand']);
            $car->setModel($carData['model']);
            $car->setCategory($carData['category']);
            $car->setDescription($carData['description']);
            $car->setPricePerDay($carData['pricePerDay']);
            $car->setSeats($carData['seats']);
            $car->setFuelType($carData['fuelType']);
            $car->setTransmission($carData['transmission']);
            $car->setYear($carData['year']);
            $car->setColor($carData['color']);
            $car->setStatus($carData['status']);
            $manager->persist($car);
            $carEntities[] = $car;
        }

        // Create sample rentals
        $rental1 = new Rental();
        $rental1->setUser($user);
        $rental1->setCar($carEntities[0]); // Toyota Camry
        $rental1->setStartDate(new \DateTime('2024-01-10'));
        $rental1->setEndDate(new \DateTime('2024-01-12'));
        $rental1->setTotalPrice(135.00); // 3 days * $45
        $rental1->setStatus('completed');
        $rental1->setNotes('Great car, very comfortable.');
        $rental1->setCreatedAt(new \DateTime('2024-01-09'));
        $manager->persist($rental1);

        $rental2 = new Rental();
        $rental2->setUser($user);
        $rental2->setCar($carEntities[1]); // Honda CR-V
        $rental2->setStartDate(new \DateTime('2024-02-15'));
        $rental2->setEndDate(new \DateTime('2024-02-20'));
        $rental2->setTotalPrice(325.00); // 5 days * $65
        $rental2->setStatus('active');
        $rental2->setNotes('Family vacation trip.');
        $rental2->setCreatedAt(new \DateTime('2024-02-14'));
        $manager->persist($rental2);

        $manager->flush();
    }
}
