<?php

namespace IlBronza\CRUD\Helpers;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\DefaultPathGenerator;

class PerModelMediaPathGenerator extends DefaultPathGenerator
{
    protected function getBasePath(Media $media): string
    {
        $modelClass = Relation::getMorphedModel($media->model_type) ?? $media->model_type;

        // Uploaders may snapshot the folder so a later config change preserves existing paths.
        $folder = $media->getCustomProperty('media_folder') ?? strtolower($modelClass::getMediaFolder());
        $pieces = [
            $folder,
            Str::slug($media->collection_name, '_'),
        ];

        return implode('/', array_merge($pieces, str_split((string) $media->getKey())));
    }
}
