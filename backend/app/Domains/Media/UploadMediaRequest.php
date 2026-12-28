<?php

namespace App\Domains\Media;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

/**
 * Input of POST /api/media: one photo (JPEG, PNG or WebP by content, at most 15 MB) and optional texts.
 */
class UploadMediaRequest extends FormRequest
{
    /** Largest upload in kilobytes. */
    public const MAX_KILOBYTES = 15 * 1024;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES, 'mimetypes:image/jpeg,image/png,image/webp'],
            'title' => ['nullable', 'string', 'max:200', 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u'],
            'alt_text' => ['nullable', 'string', 'max:300', 'not_regex:/[\x{0000}-\x{001F}\x{007F}]/u'],
        ];
    }

    /**
     * The browser type and the extension prove nothing: the content itself must be a JPEG, PNG or WebP image
     * of a usable size, so the office hears the reason at once and not after the queue.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $file = $this->file('file');
            if ($validator->errors()->has('file') || ! $file instanceof UploadedFile) {
                return;
            }
            $info = @getimagesize($file->getRealPath());
            if ($info === false || ! in_array($info[2], ImageProcessor::ACCEPTED, true)) {
                $validator->errors()->add('file', 'Kies een JPEG-, PNG- of WebP-foto.');

                return;
            }
            $problem = ImageProcessor::sizeProblem($info[0], $info[1]);
            if ($problem !== null) {
                $validator->errors()->add('file', $problem);
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['file' => 'foto', 'title' => 'titel', 'alt_text' => 'beschrijving'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.mimetypes' => 'Kies een JPEG-, PNG- of WebP-foto.',
            'file.max' => 'De foto is groter dan 15 MB.',
        ];
    }
}
