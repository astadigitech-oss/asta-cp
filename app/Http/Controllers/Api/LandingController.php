<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Portfolio;
use App\Models\Client;
use App\Models\Discover;
use App\Models\Article;
use App\Models\Mail;
use App\Models\Testimonial;
use App\Mail\ContactMessage;
use App\Support\OptimizedImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail as Mailer;
use Illuminate\Support\Facades\Storage;

class LandingController extends Controller
{
    /**
     * Helper to get full storage URL for Filament uploaded files
     */
    private function formatImageUrl($path, ?string $preset = null)
    {
        if (!$path) return null;
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        if ($preset) {
            return OptimizedImage::url($path, $preset);
        }
        return asset(Storage::url($path));
    }

    /**
     * Retrieve landing page data for React frontend from Filament models
     */
    public function getLandingData()
    {
        $payload = \Illuminate\Support\Facades\Cache::remember('landing_api_cache', 120, function () {
            $services = Service::with(['serviceListMains' => function ($query) {
            $query->orderBy('sort', 'asc');
        }])->orderBy('sort', 'asc')->get()->map(function ($service) {
            return [
                'id' => $service->id,
                'slug' => $service->slug ?? \Illuminate\Support\Str::slug(is_array($service->name) ? ($service->name['id'] ?? $service->name['en'] ?? '') : (string) $service->name),
                'name' => $service->name,
                'show_name' => $service->show_name,
                'header' => $service->header,
                'description' => $service->description,
                'short_description' => $service->short_description,
                'logo' => $this->formatImageUrl($service->logo, 'service-logo'),
                'cover_image' => $this->formatImageUrl($service->cover_image, 'service-cover'),
                'image' => collect($service->image ?? [])
                    ->map(fn (string $image) => $this->formatImageUrl($image, 'service-detail'))
                    ->filter()
                    ->values()
                    ->all(),
                'serviceListMains' => $service->serviceListMains,
                'faqs' => $service->faqs ?? [],
            ];
        });

        $portfolios = Portfolio::all()->map(function ($portfolio) {
            return [
                'id' => $portfolio->id,
                'slug' => $portfolio->slug ?? \Illuminate\Support\Str::slug(is_array($portfolio->name) ? ($portfolio->name['id'] ?? $portfolio->name['en'] ?? '') : (string) $portfolio->name),
                'name' => $portfolio->name,
                'description' => $portfolio->description,
                'type' => $portfolio->type,
                'category' => $portfolio->type, // Alias for React category filter
                'image' => $this->formatImageUrl($portfolio->image, 'portfolio-card'),
                'image_small' => $this->formatImageUrl($portfolio->image, 'portfolio-thumb'),
                'demo_url' => $portfolio->demo_url,
            ];
        });

        $clients = Client::all()->map(function ($client) {
            return [
                'id' => $client->id,
                'name' => $client->name,
                'image' => $this->formatImageUrl($client->image, 'client-logo'),
            ];
        });

        $discovers = Discover::with(['DiscoverLists' => function ($query) {
            $query->where('is_active', true)->orderBy('sort', 'asc');
        }])->orderByDesc('is_pinned')->orderByDesc('year')->orderByDesc('created_at')->get()->map(function ($discover) {
            $discoverImages = is_array($discover->image)
                ? $discover->image
                : (is_string($discover->image) && !empty($discover->image)
                    ? (json_decode($discover->image, true) ?: [$discover->image])
                    : []);

            $formattedImages = collect($discoverImages)
                ->map(fn ($img) => is_string($img) ? $this->formatImageUrl($img, 'discover-card') : null)
                ->filter()
                ->values()
                ->all();
            $rawSections = is_array($discover->content_sections)
                ? $discover->content_sections
                : (is_string($discover->content_sections) && !empty($discover->content_sections)
                    ? (json_decode($discover->content_sections, true) ?: [])
                    : []);

            $formattedSections = collect($rawSections)->map(function ($section) {
                return [
                    'media_type' => $section['media_type'] ?? (!empty($section['video_url']) ? 'video' : 'image'),
                    'image' => !empty($section['image']) ? $this->formatImageUrl($section['image'], 'discover-section') : null,
                    'video_url' => $section['video_url'] ?? null,
                    'description' => $section['description'] ?? '',
                ];
            })->values()->all();

            return [
                'id' => $discover->id,
                'name' => $discover->name,
                'slug' => $discover->slug,
                'type' => $discover->type ?: 'story',
                'year' => $discover->year,
                'short_description' => $discover->short_description,
                'content_sections' => $formattedSections,
                'show_name' => $discover->show_name,
                'is_pinned' => $discover->is_pinned,
                'is_highlight' => (bool) $discover->is_highlight,
                'logo' => $this->formatImageUrl($discover->logo, 'discover-logo'),
                'image' => $formattedImages,
                'created_at' => $discover->created_at ? $discover->created_at->toISOString() : null,
                'DiscoverLists' => $discover->DiscoverLists,
            ];
        });

        $testimonials = Testimonial::activeForLanding()
            ->orderBy('sort', 'asc')
            ->get()
            ->map(function ($testimonial) {
                return [
                    'id' => $testimonial->id,
                    'name' => $testimonial->name,
                    'role' => $testimonial->role,
                    'org' => $testimonial->org,
                    'quote' => $testimonial->quote,
                    'source_url' => Testimonial::hasPublicSource($testimonial->source_url)
                        ? $testimonial->source_url
                        : null,
                    'avatar' => $this->formatImageUrl($testimonial->avatar, 'testimonial-avatar'),
                    'tag' => $testimonial->tag,
                    'rating' => $testimonial->rating,
                ];
            });

        $articles = Article::query()
            ->where('is_published', true)
            ->where(function ($q) {
                $q->whereNull('published_at')
                  ->orWhere('published_at', '<=', now());
            })
            ->latest('published_at')
            ->take(3)
            ->get()
            ->map(function ($article) {
                return [
                    'id' => $article->id,
                    'title' => $article->title,
                    'slug' => $article->slug,
                    'thumbnail' => $this->formatImageUrl($article->thumbnail, 'article-thumb'),
                    'excerpt' => $article->excerpt,
                    'author' => $article->author ?? 'ASTA Digital Team',
                    'category' => $article->category ?? 'Technology',
                    'published_at' => $article->published_at?->format('d M Y') ?? $article->created_at->format('d M Y'),
                ];
            });

            return [
                'services' => $services,
                'portfolios' => $portfolios,
                'clients' => $clients,
                'discovers' => $discovers,
                'testimonials' => $testimonials,
                'articles' => $articles,
            ];
        });

        return response()->json($payload);
    }

    /**
     * Retrieve single portfolio detail for React frontend
     */
    public function getPortfolioDetail($id)
    {
        $decoded = urldecode((string) $id);
        $slugified = \Illuminate\Support\Str::slug($decoded);
        $portfolio = Portfolio::where(function ($q) use ($id, $decoded, $slugified) {
            $q->where('slug', $id)
              ->orWhere('slug', $decoded)
              ->orWhere('slug', $slugified);
            if (is_numeric($id)) {
                $q->orWhere('id', (int) $id);
            } else {
                $q->orWhere('id', $id)
                  ->orWhere('name', 'like', "%{$decoded}%");
            }
        })->first();

        if (!$portfolio) {
            return response()->json([
                'status' => 'error',
                'message' => 'Portfolio not found',
            ], 404);
        }

        $formattedImage = $this->formatImageUrl($portfolio->image, 'portfolio-card');
        $formattedThumb = $this->formatImageUrl($portfolio->image, 'portfolio-thumb');

        // Other related portfolios
        $otherPortfolios = Portfolio::where('id', '!=', $portfolio->id)
            ->orderBy('sort', 'asc')
            ->limit(3)
            ->get()
            ->map(function ($item) {
                return [
                    'id' => $item->id,
                    'slug' => $item->slug ?? \Illuminate\Support\Str::slug(is_array($item->name) ? ($item->name['id'] ?? $item->name['en'] ?? '') : (string) $item->name),
                    'name' => $item->name,
                    'type' => $item->type,
                    'category' => $item->type === 'mobile' ? 'Mobile' : 'Desktop',
                    'image' => $this->formatImageUrl($item->image, 'portfolio-thumb'),
                    'demo_url' => $item->demo_url,
                ];
            });

        $cleanDesc = strip_tags($portfolio->description ?? '');
        $metaDesc = \Illuminate\Support\Str::limit($cleanDesc, 160) ?: "Portofolio proyek {$portfolio->name} oleh ASTA Digital Agency.";

        return response()->json([
            'id' => $portfolio->id,
            'slug' => $portfolio->slug ?? \Illuminate\Support\Str::slug(is_array($portfolio->name) ? ($portfolio->name['id'] ?? $portfolio->name['en'] ?? '') : (string) $portfolio->name),
            'name' => $portfolio->name,
            'description' => $portfolio->description,
            'type' => $portfolio->type,
            'category' => $portfolio->type === 'mobile' ? 'Mobile' : 'Desktop',
            'image' => $formattedImage,
            'image_small' => $formattedThumb,
            'demo_url' => $portfolio->demo_url,
            'created_at' => $portfolio->created_at ? $portfolio->created_at->format('d M Y') : null,
            'updated_at' => $portfolio->updated_at ? $portfolio->updated_at->toISOString() : null,
            'other_portfolios' => $otherPortfolios,
            'seo' => [
                'meta_title' => "{$portfolio->name} — Portofolio ASTA Digital Agency",
                'meta_description' => $metaDesc,
                'canonical_url' => url('/portfolio/' . ($portfolio->slug ?: $portfolio->id)),
                'og_title' => "{$portfolio->name} — Portofolio ASTA Digital Agency",
                'og_description' => $metaDesc,
                'og_image' => $formattedImage,
                'og_type' => 'website',
                'twitter_card' => 'summary_large_image',
                'twitter_title' => "{$portfolio->name} — Portofolio ASTA Digital Agency",
                'twitter_description' => $metaDesc,
                'twitter_image' => $formattedImage,
            ],
        ]);
    }

    /**
     * Retrieve single service detail for React frontend
     */
    public function getServiceDetail($id)
    {
        $decoded = urldecode((string) $id);
        $slugified = \Illuminate\Support\Str::slug($decoded);
        $service = Service::with(['serviceListMains' => function ($query) {
            $query->orderBy('sort', 'asc');
        }])->where(function ($q) use ($id, $decoded, $slugified) {
            $q->where('slug', $id)
              ->orWhere('slug', $decoded)
              ->orWhere('slug', $slugified);
            if (is_numeric($id)) {
                $q->orWhere('id', (int) $id);
            } else {
                $q->orWhere('id', $id)
                  ->orWhere('name', 'like', "%{$decoded}%");
            }
        })->first();

        if (!$service) {
            return response()->json([
                'status' => 'error',
                'message' => 'Service not found',
            ], 404);
        }

        try {
            $seo = $service->seoData();
        } catch (\Throwable $e) {
            $seo = null;
        }

        $formattedImages = collect($service->image ?? [])
            ->map(fn (string $image) => $this->formatImageUrl($image, 'service-detail'))
            ->filter()
            ->values()
            ->all();

        return response()->json([
            'id' => $service->id,
            'slug' => $service->slug ?? \Illuminate\Support\Str::slug(is_array($service->name) ? ($service->name['id'] ?? $service->name['en'] ?? '') : (string) $service->name),
            'name' => $service->name,
            'show_name' => $service->show_name,
            'header' => $service->header,
            'description' => $service->description,
            'short_description' => $service->short_description,
            'logo' => $this->formatImageUrl($service->logo, 'service-logo'),
            'cover_image' => $this->formatImageUrl($service->cover_image, 'service-cover'),
            'image' => $formattedImages,
            'serviceListMains' => $service->serviceListMains,
            'faqs' => $service->faqs ?? [],
            'created_at' => $service->created_at ? $service->created_at->toISOString() : null,
            'updated_at' => $service->updated_at ? $service->updated_at->toISOString() : null,
            'seo' => [
                'meta_title' => $seo?->title ?? (is_array($service->name) ? ($service->name['id'] ?? reset($service->name)) : $service->name),
                'meta_description' => $seo?->description ?? strip_tags(is_array($service->short_description) ? ($service->short_description['id'] ?? reset($service->short_description)) : ($service->short_description ?? '')),
                'canonical_url' => $seo?->canonical ?: url("/services/" . ($service->slug ?: $service->id)),
                'robots' => $seo?->robots ?? 'index, follow',
                'og_title' => $seo?->ogTitle ?? ($seo?->title ?? (is_array($service->name) ? ($service->name['id'] ?? reset($service->name)) : $service->name)),
                'og_description' => $seo?->ogDescription ?? ($seo?->description ?? strip_tags(is_array($service->short_description) ? ($service->short_description['id'] ?? reset($service->short_description)) : ($service->short_description ?? ''))),
                'og_image' => $seo?->ogImage ?? ($formattedImages[0] ?? $this->formatImageUrl($service->cover_image, 'service-cover') ?? $this->formatImageUrl($service->logo, 'service-logo')),
                'og_type' => 'website',
                'twitter_card' => 'summary_large_image',
                'twitter_title' => $seo?->twitterTitle ?? ($seo?->title ?? (is_array($service->name) ? ($service->name['id'] ?? reset($service->name)) : $service->name)),
                'twitter_description' => $seo?->twitterDescription ?? ($seo?->description ?? strip_tags(is_array($service->short_description) ? ($service->short_description['id'] ?? reset($service->short_description)) : ($service->short_description ?? ''))),
                'twitter_image' => $seo?->twitterImage ?? ($formattedImages[0] ?? null),
            ],
        ]);
    }

    /**
     * Retrieve single discover detail for React frontend
     */
    public function getDiscoverDetail($id)
    {
        $decoded = urldecode((string) $id);
        $slugified = \Illuminate\Support\Str::slug($decoded);

        $discover = Discover::with(['DiscoverLists' => function ($query) {
            $query->where('is_active', true)->orderBy('sort', 'asc');
        }])->where(function ($q) use ($id, $decoded, $slugified) {
            $q->where('slug', $id)
              ->orWhere('slug', $decoded)
              ->orWhere('slug', $slugified)
              ->orWhere('slug', 'like', "%]{$id}%")
              ->orWhere('slug', 'like', "%]{$decoded}%")
              ->orWhere('slug', 'like', "%]{$slugified}%");

            if (is_numeric($id)) {
                $q->orWhere('id', (int) $id);
            }
        })->first();

        if (!$discover) {
            return response()->json([
                'status' => 'error',
                'message' => 'Discover not found',
            ], 404);
        }

        $discoverImages = is_array($discover->image)
            ? $discover->image
            : (is_string($discover->image) && !empty($discover->image)
                ? (json_decode($discover->image, true) ?: [$discover->image])
                : []);

        $formattedImages = collect($discoverImages)
            ->map(fn ($img) => is_string($img) ? $this->formatImageUrl($img, 'discover-card') : null)
            ->filter()
            ->values()
            ->all();
        $discoverOgImage = isset($discoverImages[0]) && is_string($discoverImages[0])
            ? $this->formatImageUrl($discoverImages[0])
            : null;

        $rawSections = is_array($discover->content_sections)
            ? $discover->content_sections
            : (is_string($discover->content_sections) && !empty($discover->content_sections)
                ? (json_decode($discover->content_sections, true) ?: [])
                : []);

        $formattedSections = collect($rawSections)->map(function ($section) {
            return [
                'media_type' => $section['media_type'] ?? (!empty($section['video_url']) ? 'video' : 'image'),
                'image' => !empty($section['image']) ? $this->formatImageUrl($section['image'], 'discover-section') : null,
                'video_url' => $section['video_url'] ?? null,
                'description' => $section['description'] ?? '',
            ];
        })->values()->all();

        return response()->json([
            'id' => $discover->id,
            'name' => $discover->name,
            'slug' => $discover->slug,
            'type' => $discover->type ?: 'story',
            'year' => $discover->year,
            'short_description' => $discover->short_description,
            'content_sections' => $formattedSections,
            'show_name' => $discover->show_name,
            'is_pinned' => $discover->is_pinned,
            'is_highlight' => (bool) $discover->is_highlight,
            'logo' => $this->formatImageUrl($discover->logo, 'discover-logo'),
            'image' => $formattedImages,
            'created_at' => $discover->created_at ? $discover->created_at->toISOString() : null,
            'DiscoverLists' => $discover->DiscoverLists,
            'seo' => (function () use ($discover, $formattedImages, $discoverOgImage) {
                try {
                    $seo = $discover->seoData();
                    $keywords = '';
                    if ($seo && !empty($seo->focusKeywords)) {
                        $keywords = collect($seo->focusKeywords)
                            ->map(fn ($k) => is_array($k) ? ($k['keyword'] ?? '') : (is_object($k) ? ($k->keyword ?? '') : (string) $k))
                            ->filter()
                            ->implode(', ');
                    }
                    $canonicalUrl = $seo?->canonical ?? url("/id/discover/" . ($discover->slug ?: $discover->id));
                    return [
                        'meta_title' => $seo?->title ?? $discover->name,
                        'meta_description' => $seo?->description ?? strip_tags($discover->short_description ?? ''),
                        'canonical_url' => $canonicalUrl,
                        'robots' => $seo?->robots ?? 'index, follow',
                        'og_title' => $seo?->ogTitle ?? ($seo?->title ?? $discover->name),
                        'og_description' => $seo?->ogDescription ?? ($seo?->description ?? strip_tags($discover->short_description ?? '')),
                        'og_image' => $seo?->ogImage ?? ($discoverOgImage ?? ($formattedImages[0] ?? null)),
                        'og_type' => $seo?->ogType ?? 'article',
                        'twitter_title' => $seo?->twitterTitle ?? ($seo?->title ?? $discover->name),
                        'twitter_description' => $seo?->twitterDescription ?? ($seo?->description ?? strip_tags($discover->short_description ?? '')),
                        'twitter_image' => $seo?->twitterImage ?? ($discoverOgImage ?? ($formattedImages[0] ?? null)),
                        'keywords' => $keywords,
                        'schema_jsonld' => $seo?->schemaJsonld,
                    ];
                } catch (\Throwable $e) {
                    return [
                        'meta_title' => $discover->name,
                        'meta_description' => strip_tags($discover->short_description ?? ''),
                    ];
                }
            })(),
        ]);
    }

    /**
     * Store contact message from React frontend into Mail model (Filament)
     */
    public function submitContact(Request $request)
    {
        $validated = $request->validate([
            'full_name' => 'nullable|string|max:255',
            'name' => 'nullable|string|max:255',
            'first_name' => 'nullable|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'organization' => 'nullable|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:50',
            'message' => 'required|string|max:5000',
            'website_hp' => 'nullable|string', // Honeypot field
            '_timer' => 'nullable|numeric',    // JS mount timestamp
        ]);

        // 1. Honeypot check: If honeypot is filled, return silent fake success
        if (!empty($validated['website_hp'])) {
            \Illuminate\Support\Facades\Log::info('Spam bot detected via honeypot field', ['ip' => $request->ip()]);
            return response()->json([
                'status' => 'success',
                'message' => __('messages.contact_success'),
            ], 201);
        }

        // 2. Submission speed check: Submitting faster than 2 seconds indicates automated bot
        if (!empty($validated['_timer'])) {
            $renderTimeSeconds = floatval($validated['_timer']) / 1000.0;
            $elapsed = microtime(true) - $renderTimeSeconds;
            if ($elapsed > 0 && $elapsed < 2.0) {
                \Illuminate\Support\Facades\Log::info('Spam bot detected via fast submission', ['ip' => $request->ip(), 'elapsed' => $elapsed]);
                return response()->json([
                    'status' => 'success',
                    'message' => __('messages.contact_success'),
                ], 201);
            }
        }

        // 3. Spam link detection: Reject messages with more than 2 HTTP/HTTPS links
        $urlCount = preg_match_all('/https?:\/\//i', $validated['message']);
        if ($urlCount > 2) {
            \Illuminate\Support\Facades\Log::info('Spam bot detected via excessive links', ['ip' => $request->ip(), 'url_count' => $urlCount]);
            return response()->json([
                'status' => 'success',
                'message' => __('messages.contact_success'),
            ], 201);
        }

        $fullName = trim((string) ($validated['full_name'] ?? $validated['name'] ?? ''));
        if ($fullName === '') {
            $fullName = trim(implode(' ', array_filter([
                $validated['first_name'] ?? null,
                $validated['last_name'] ?? null,
            ], static fn ($part) => trim((string) $part) !== '')));
        }
        if ($fullName === '') {
            $fullName = 'Guest';
        }

        $organization = !empty($validated['organization']) ? trim((string) $validated['organization']) : null;

        $mail = Mail::create([
            'full_name' => $fullName,
            'organization' => $organization,
            'email' => $validated['email'],
            'phone' => !empty($validated['phone']) ? $validated['phone'] : null,
            'message' => $validated['message'],
            'status' => 'not_answered',
        ]);

        try {
            Mailer::to(config('mail.contact_to'))->send(new ContactMessage($mail));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Failed sending contact notification email: ' . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => __('messages.contact_success'),
            'data' => $mail,
        ], 201);
    }
}
