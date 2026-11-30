<?php

declare(strict_types=1);

namespace CentralExchange\Controller;

use CentralExchange\Http\Request;
use CentralExchange\Http\Response;
use CentralExchange\Navigation\AdminNavigation;
use CentralExchange\View\View;

/**
 * Bereiche der Navigation, die noch nicht umgesetzt sind. So ist die
 * Navigation (F-UI-01) vollständig klickbar, ohne tote Links.
 */
final class PlaceholderController
{
    public function __construct(private readonly View $view)
    {
    }

    public function show(Request $request): Response
    {
        $label = 'Bereich';
        foreach (AdminNavigation::items() as $item) {
            if ($item['path'] === $request->path) {
                $label = $item['label'];
            }
        }

        return new Response($this->view->render('placeholder', ['title' => $label], 'layout'));
    }
}
