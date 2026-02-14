<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class StorageService
{
    /**
     * Store uploaded media file with unique filename in date-based subdirectories.
     *
     * @param UploadedFile $file The uploaded file
     * @param string $type The media type (IMAGE, VIDEO, REEL)
     * @return string The storage path of the saved file
     */
    public function storeMedia(UploadedFile $file, string $type): string
    {
        $datePath = $this->generateDatePath();
        $extension = $file->getClientOriginalExtension();
        $hash = hash('sha256', $file->getContent());
        $timestamp = time();
        $filename = "{$hash}_{$timestamp}.{$extension}";
        
        $path = "{$datePath}/{$filename}";
        
        Storage::disk('public')->put($path, $file->getContent());
        
        return $path;
    }

    /**
     * Get the public URL for a stored media file.
     *
     * @param string $path The storage path
     * @return string The public URL
     */
    public function getPublicUrl(string $path): string
    {
        return Storage::url($path);
    }

    /**
     * Delete a media file from storage.
     *
     * @param string $path The storage path
     * @return bool True if deleted successfully, false otherwise
     */
    public function deleteMedia(string $path): bool
    {
        return Storage::disk('public')->delete($path);
    }

    /**
     * Generate a date-based path for organizing media files.
     *
     * @return string The date path in Y/m/d format
     */
    public function generateDatePath(): string
    {
        return date('Y/m/d');
    }
}
