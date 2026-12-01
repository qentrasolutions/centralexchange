<?php

declare(strict_types=1);

namespace Cenx\Controller;

use Cenx\Http\Request;
use Cenx\Http\Response;
use Cenx\Navigation\AdminNavigation;
use Cenx\View\View;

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
        $label = t('Bereich');
        foreach (AdminNavigation::items() as $item) {
            if ($item['path'] === $request->path) {
                $label = t($item['label']);
            }
        }

        return new Response($this->view->render('placeholder', ['title' => $label], 'layout'));
    }
}
