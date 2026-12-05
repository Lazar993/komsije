<?php

declare(strict_types=1);

namespace App\Http\Requests\Announcement;

use Illuminate\Foundation\Http\FormRequest;

final class StoreAnnouncementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'building_id' => ['required', 'integer'],
            'content' => ['required', 'string', 'max:10000'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['file', 'mimes:jpg,jpeg,png,gif,webp', 'max:10240'],
            'is_important' => ['nullable', 'boolean'],
            'link_url' => ['nullable', 'url', 'max:2048'],
            'links' => ['nullable', 'array', 'max:20'],
            'links.*' => ['nullable', 'url', 'max:2048'],
            'published_at' => ['nullable', 'date'],
            'title' => ['required', 'string', 'max:255'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:pdf,doc,docx', 'max:20480'],
        ];
    }
}
