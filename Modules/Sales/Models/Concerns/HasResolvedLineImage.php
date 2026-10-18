<?php

namespace Modules\Sales\Models\Concerns;

use Illuminate\Support\Facades\Storage;

/**
 * Shared by SalesQuoteLine and BoqLine: resolves which photo to show for
 * a line, same fallback shape as the existing getDisplayDescriptionAttribute()
 * on both models - own uploaded image (SalesQuoteLine only; BoqLine has no
 * such column) -> the catalog item's photo -> the product variant's primary
 * photo. Catalog item images live on the 'uploads' disk, variant images on
 * 'public' (see SalesQuoteCatalogController / Inventory's ProductController)
 * - callers that need to embed the raw bytes (PDF base64) should use
 * resolvedImageSource() directly rather than re-deriving the disk.
 */
trait HasResolvedLineImage
{
    /**
     * @return array{disk: string, path: string}|null
     */
    public function resolvedImageSource(): ?array
    {
        if (isset($this->attributes['image_path']) && $this->image_path) {
            return ['disk' => 'uploads', 'path' => $this->image_path];
        }

        if ($this->catalogItem?->image_path) {
            return ['disk' => 'uploads', 'path' => $this->catalogItem->image_path];
        }

        if ($this->variant?->display_image_path) {
            return ['disk' => 'public', 'path' => $this->variant->display_image_path];
        }

        return null;
    }

    public function getResolvedImageUrlAttribute(): ?string
    {
        $source = $this->resolvedImageSource();

        return $source ? Storage::disk($source['disk'])->url($source['path']) : null;
    }
}
