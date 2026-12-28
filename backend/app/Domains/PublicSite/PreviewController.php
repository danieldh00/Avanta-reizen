<?php

namespace App\Domains\PublicSite;

use App\Domains\Blog\Post;
use App\Domains\Pages\Page;
use Illuminate\Http\JsonResponse;

/**
 * Preview of a concept: the editor (right "content") asks for a temporary address, the public site reads the concept
 * behind it in the same shape as published content. The answers are never cached.
 */
class PreviewController
{
    public function __construct(
        private readonly PreviewLinks $links,
        private readonly PublicPages $pages,
        private readonly PublicBlog $blog,
    ) {}

    /**
     * POST /api/paginas/{page}/voorbeeld: a temporary address that shows the page with its concept.
     */
    public function page(Page $page): JsonResponse
    {
        return response()->json(['path' => $this->links->create($page)], 201);
    }

    /**
     * POST /api/blog/{post}/voorbeeld: a temporary address that shows the post with its concept.
     */
    public function post(Post $post): JsonResponse
    {
        return response()->json(['path' => $this->links->create($post)], 201);
    }

    /**
     * GET /api/public/voorbeeld/{token}: the concept behind a temporary address, for the public site.
     */
    public function show(string $token): JsonResponse
    {
        $content = $this->links->find($token);
        $headers = ['Cache-Control' => 'no-store, private'];
        if ($content === null) {
            return response()->json(['message' => 'Niet gevonden.'], 404, $headers);
        }

        return response()->json([
            'kind' => $content instanceof Page ? 'page' : 'post',
            'concept' => $content->draft !== null,
            'edit_path' => ($content instanceof Page ? '/app/paginas/' : '/app/blog/').$content->id,
            'content' => $content instanceof Page ? $this->pages->preview($content) : $this->blog->preview($content),
        ], 200, $headers);
    }
}
