<?php

namespace App\Filament\Resources\Testimonials\Pages;

use App\Filament\Resources\Testimonials\TestimonialResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTestimonial extends CreateRecord
{
    use \App\Filament\Concerns\WritesLanguages;

    protected static string $resource = TestimonialResource::class;
}
