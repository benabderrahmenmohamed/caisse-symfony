<?php

namespace App\Repository;

use App\Entity\CafeTable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * find(), findAll() and findOneBy() already exist in the parent class.
 */
class CafeTableRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CafeTable::class);
    }
}
