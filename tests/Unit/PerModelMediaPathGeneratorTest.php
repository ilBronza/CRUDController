<?php

namespace IlBronza\CRUD\Tests\Unit;

use IlBronza\CRUD\Helpers\PerModelMediaPathGenerator;
use IlBronza\CRUD\Tests\Fixtures\Models\MediaGadget;
use IlBronza\CRUD\Tests\TestCase;
use Illuminate\Database\Eloquent\Relations\Relation;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class PerModelMediaPathGeneratorTest extends TestCase
{
    public function test_alias_and_fqcn_share_legacy_paths_and_snapshots_preserve_case(): void
    {
        $previous = Relation::morphMap();
        Relation::morphMap(['media_gadget' => MediaGadget::class]);
        try {
            $media = new Media;
            $media->id = 123;
            $media->model_type = 'media_gadget';
            $media->collection_name = 'Original files';
            $generator = new PerModelMediaPathGenerator;
            $this->assertSame('mediagadget/original_files/1/2/3/', $generator->getPath($media));
            $media->model_type = MediaGadget::class;
            $this->assertSame('mediagadget/original_files/1/2/3/', $generator->getPath($media));
            $media->setCustomProperty('media_folder', 'PBX/Audio');
            $this->assertSame('PBX/Audio/original_files/1/2/3/', $generator->getPath($media));
            $this->assertSame('PBX/Audio/original_files/1/2/3/conversions/', $generator->getPathForConversions($media));
            $this->assertSame('PBX/Audio/original_files/1/2/3/responsive-images/', $generator->getPathForResponsiveImages($media));
        } finally {
            Relation::morphMap($previous, false);
        }
    }
}
