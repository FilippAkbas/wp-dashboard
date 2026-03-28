<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class PluginLibraryController extends Controller
{
    private string $jsonPath;

    public function __construct()
    {
        $this->jsonPath = config('wordpress.root') . '/plugins.json';
    }

    public function index(): JsonResponse
    {
        return response()->json($this->read());
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'slug' => ['required', 'string', 'regex:/^[a-zA-Z0-9_\-]+$/'],
            'name' => ['required', 'string', 'max:100'],
            'url'  => ['required', 'url'],
        ]);

        $plugins = $this->read();

        if (collect($plugins)->contains('slug', $request->slug)) {
            return response()->json(['error' => 'Plugin with this slug already exists'], 422);
        }

        $plugins[] = [
            'slug' => $request->slug,
            'name' => $request->name,
            'url'  => $request->url,
        ];

        $this->write($plugins);

        return response()->json(['success' => true]);
    }

    public function update(Request $request, string $slug): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'url'  => ['required', 'url'],
        ]);

        $plugins = $this->read();
        $found   = false;

        foreach ($plugins as &$plugin) {
            if ($plugin['slug'] === $slug) {
                $plugin['name'] = $request->name;
                $plugin['url']  = $request->url;
                $found = true;
                break;
            }
        }

        if (!$found) {
            return response()->json(['error' => 'Plugin not found'], 404);
        }

        $this->write($plugins);

        return response()->json(['success' => true]);
    }

    public function destroy(string $slug): JsonResponse
    {
        $plugins = array_values(
            array_filter($this->read(), fn($p) => $p['slug'] !== $slug)
        );

        $this->write($plugins);

        return response()->json(['success' => true]);
    }

    private function read(): array
    {
        if (!file_exists($this->jsonPath)) return [];
        $data = json_decode(file_get_contents($this->jsonPath), true);
        return is_array($data) ? $data : [];
    }

    private function write(array $plugins): void
    {
        file_put_contents(
            $this->jsonPath,
            json_encode(array_values($plugins), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
    }
}
