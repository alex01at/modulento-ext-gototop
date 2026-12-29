<?php

declare(strict_types=1);

namespace Modulento\GoToTop;

use Modulento\Core\Controller\Controller;
use Modulento\Core\Support\Session;

final class SettingsController extends Controller
{
    public function form(array $params): void
    {
        $this->render('@gototop/settings.twig', [
            'style' => Style::load($this->app->settings)->values,
            'choices' => Style::CHOICES,
            'numbers' => Style::NUMBERS,
        ]);
    }

    public function save(array $params): void
    {
        if (isset($_POST['reset'])) {
            $this->app->settings->forget(Style::SETTING);
            Session::flash('success', $this->app->translator->trans('gototop.reset_done'));
        } else {
            Style::fromForm($_POST)->store($this->app->settings);
            Session::flash('success', $this->app->translator->trans('gototop.saved'));
        }
        $this->redirect('/admin/go-to-top');
    }

    /** The chosen values as a stylesheet: the site's security policy allows no inline styles. */
    public function stylesheet(array $params): void
    {
        $style = Style::load($this->app->settings);
        header('Content-Type: text/css; charset=utf-8');
        // An older address (a page still open somewhere) gets the current values, but is not kept.
        header('Cache-Control: ' . ('/go-to-top/' . $params['file'] === $style->address() ? 'public, max-age=31536000, immutable' : 'no-cache'));
        echo $style->css();
    }
}
