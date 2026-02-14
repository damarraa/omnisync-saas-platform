<?php

namespace Tests\Unit;

use App\Services\StorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorageServiceTest extends TestCase
{
    protected StorageService $storageService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storageService = new StorageService();
        Storage::fake('public');
    }

    public function test_store_media_creates_file_with_unique_filename(): void
    {
        $file = UploadedFile::fake()->image('test.jpg');
        
        $path = $this->storageService->storeMedia($file, 'IMAGE');
        
        Storage::disk('public')->assertExists($path);
        $this->assertStringContainsString(date('Y/m/d'), $path);
        $this->assertStringEndsWith('.jpg', $path);
    }

    public function test_store_media_generates_unique_filenames_for_same_content(): void
    {
        $file1 = UploadedFile::fake()->image('test1.jpg');
        $file2 = UploadedFile::fake()->image('test2.jpg');
        
        $path1 = $this->storageService->storeMedia($file1, 'IMAGE');
        sleep(1); // Ensure different timestamp
        $path2 = $this->storageService->storeMedia($file2, 'IMAGE');
        
        $this->assertNotEquals($path1, $path2);
    }

    public function test_get_public_url_returns_valid_url(): void
    {
        $file = UploadedFile::fake()->image('test.jpg');
        $path = $this->storageService->storeMedia($file, 'IMAGE');
        
        $url = $this->storageService->getPublicUrl($path);
        
        $this->assertStringContainsString('/storage/', $url);
        $this->assertStringContainsString($path, $url);
    }

    public function test_delete_media_removes_file(): void
    {
        $file = UploadedFile::fake()->image('test.jpg');
        $path = $this->storageService->storeMedia($file, 'IMAGE');
        
        Storage::disk('public')->assertExists($path);
        
        $result = $this->storageService->deleteMedia($path);
        
        $this->assertTrue($result);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_delete_media_handles_nonexistent_file(): void
    {
        // Laravel's Storage::delete() returns true even for non-existent files
        $result = $this->storageService->deleteMedia('nonexistent/path.jpg');
        
        $this->assertTrue($result);
    }

    public function test_generate_date_path_returns_correct_format(): void
    {
        $datePath = $this->storageService->generateDatePath();
        
        $this->assertEquals(date('Y/m/d'), $datePath);
        $this->assertMatchesRegularExpression('/^\d{4}\/\d{2}\/\d{2}$/', $datePath);
    }

    public function test_store_media_organizes_files_by_date(): void
    {
        $file = UploadedFile::fake()->image('test.jpg');
        
        $path = $this->storageService->storeMedia($file, 'IMAGE');
        
        $expectedDatePath = date('Y/m/d');
        $this->assertStringStartsWith($expectedDatePath, $path);
    }

    public function test_store_media_handles_video_files(): void
    {
        $file = UploadedFile::fake()->create('video.mp4', 1000, 'video/mp4');
        
        $path = $this->storageService->storeMedia($file, 'VIDEO');
        
        Storage::disk('public')->assertExists($path);
        $this->assertStringEndsWith('.mp4', $path);
    }
}
