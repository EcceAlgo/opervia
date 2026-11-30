<?php

namespace App\Service;

use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Component\HttpFoundation\Request;

final class WorkLists
{
    /** @param list<string> $fields Fixed DQL paths supplied by the caller. */
    public function search(QueryBuilder $query, string $term, array $fields): void
    {
        if ($term === '') {
            return;
        }

        $or = $query->expr()->orX();
        foreach ($fields as $field) {
            $or->add(sprintf('LOWER(%s) LIKE :search', $field));
        }
        $query->andWhere($or)->setParameter('search', '%'.strtr(mb_strtolower($term), ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']).'%');
    }

    public function page(QueryBuilder $query, Request $request): array
    {
        $length = 20;
        $page = max(1, min(100000, $request->query->getInt('page', 1)));
        $paginator = new Paginator($query->getQuery()->setFirstResult(($page - 1) * $length)->setMaxResults($length), false);

        return [
            'items' => iterator_to_array($paginator->getIterator(), false),
            'page' => $page,
            'pages' => max(1, (int) ceil(count($paginator) / $length)),
        ];
    }
}
