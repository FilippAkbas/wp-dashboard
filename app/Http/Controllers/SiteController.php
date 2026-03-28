<?php

namespace App\Http\Controllers;

use App\Services\SiteService;
use App\Services\SiteSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SiteController extends Controller
{
    public function __construct(
        private SiteService         $siteService,
        private SiteSettingsService $settingsService,
    ) {}

    public function index(): Response
    {
        $sites = $this->siteService->all();

        return Inertia::render('Sites/Index', [
            'sites'        => $sites,
            'themes'       => $this->siteService->getThemes(),
            'plugins'      => $this->siteService->getPlugins(),
            'site_domains' => array_column($sites, 'domain'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'domain'      => ['required', 'string', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9\-\.]+\.[a-zA-Z]{2,}$/'],
            'title'       => ['nullable', 'string', 'max:100'],
            'admin_email' => ['nullable', 'email'],
            'theme'       => ['nullable', 'string', 'regex:/^[a-zA-Z0-9_\-]*$/'],
            'plugins'     => ['nullable', 'array'],
            'plugins.*'   => ['string', 'regex:/^[a-zA-Z0-9_\-]+$/'],
        ]);

        $result = $this->siteService->create(
            $request->domain,
            $request->input('title') ?? $request->domain,
            $request->input('admin_email') ?? ('admin@' . $request->domain),
            $request->input('theme') ?? '',
            $request->input('plugins') ?? [],
        );

        if (!$result['success']) {
            return back()->with('error', $result['error'] ?? 'Failed to create site');
        }

        // Автоматически ставим Noindex для нового сайта
        $this->settingsService->saveSettings($request->domain, ['indexing' => 'noindex']);

        return redirect()->route('sites.index')->with('success', "Site {$request->domain} created successfully");
    }

    public function destroy(string $domain): RedirectResponse
    {
        $result = $this->siteService->delete($domain);

        if (!$result['success']) {
            return back()->with('error', $result['error'] ?? 'Failed to delete site');
        }

        return redirect()->route('sites.index')->with('success', "Site {$domain} deleted");
    }

    public function start(string $domain): RedirectResponse
    {
        $result = $this->siteService->start($domain);

        if (!$result['success']) {
            return back()->with('error', 'Failed to start: ' . ($result['error'] ?? ''));
        }

        return back()->with('success', "Site {$domain} started");
    }

    public function stop(string $domain): RedirectResponse
    {
        $result = $this->siteService->stop($domain);

        if (!$result['success']) {
            return back()->with('error', 'Failed to stop: ' . ($result['error'] ?? ''));
        }

        return back()->with('success', "Site {$domain} stopped");
    }

    public function clearCache(string $domain): RedirectResponse
    {
        $result = $this->siteService->clearCache($domain);

        if (!$result['success']) {
            $errors = implode(', ', $result['errors'] ?? []);
            return back()->with('error', "Cache clear errors: {$errors}");
        }

        return back()->with('success', "Cache cleared for {$domain}");
    }

    public function activateTheme(string $domain, Request $request): RedirectResponse
    {
        $request->validate([
            'theme' => ['required', 'string', 'regex:/^[a-zA-Z0-9_\-]+$/'],
        ]);

        $result = $this->siteService->activateTheme($domain, $request->input('theme'));

        if (!$result['success']) {
            return back()->with('error', 'Не удалось применить тему: ' . ($result['error'] ?: $result['output']));
        }

        return back()->with('success', "Тема применена на {$domain}");
    }

    public function wpLogin(string $domain)
    {
        $result = $this->siteService->getWpLoginUrl($domain);

        if (!$result['success']) {
            return back()->with('error', $result['error'] ?? 'Cannot get login URL');
        }

        return redirect()->away($result['url']);
    }
}
