<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Modules\Finance\Models\AccountMapping;
use Modules\Finance\Models\FinanceAccount;

class Company extends Model
{
    protected $fillable = [
        'name',
        'email',
        'phone',
        'address',
        'website',
        'logo_path',
        'theme_mode',
        'theme_accent',
        'theme_sidebar',
        'rc_number',
        'tagline',
        'bank_name',
        'bank_account_name',
        'bank_account_number',
    ];

    protected $appends = ['logo_url'];

    /**
     * Public URL for the uploaded logo, for previewing in the UI.
     */
    public function getLogoUrlAttribute(): ?string
    {
        if (empty($this->logo_path) || !Storage::disk('uploads')->exists($this->logo_path)) {
            return null;
        }

        return Storage::disk('uploads')->url($this->logo_path);
    }

    /**
     * Base64 data URI for the company logo, suitable for embedding in DomPDF
     * views (which can't reliably fetch storage:// or remote URLs).
     */
    public function getLogoDataUriAttribute(): ?string
    {
        if (empty($this->logo_path) || !Storage::disk('uploads')->exists($this->logo_path)) {
            return null;
        }

        $mime = Storage::disk('uploads')->mimeType($this->logo_path) ?: 'image/png';
        $contents = Storage::disk('uploads')->get($this->logo_path);

        return 'data:'.$mime.';base64,'.base64_encode($contents);
    }

    public function financeAccountMapping()
    {
        return $this->hasOne(\Modules\Finance\Models\AccountMapping::class, 'company_id', 'id');
    }

    public function financeAccounts()
    {
        return $this->hasMany(\Modules\Finance\Models\FinanceAccount::class, 'company_id', 'id');
    }

    /**
     * Users whose home company (company_id) is this company.
     */
    public function homeUsers()
    {
        return $this->hasMany(User::class, 'company_id');
    }

    /**
     * Users granted additional visibility into this company (beyond
     * their home company) via the company_user pivot.
     */
    public function users()
    {
        return $this->belongsToMany(User::class)->withPivot('is_default')->withTimestamps();
    }

    public function projects()
    {
        return $this->hasMany(\Modules\Projects\Models\Project::class, 'company_id');
    }

    public function customers()
    {
        return $this->hasMany(\Modules\CRM\Models\Customer::class, 'company_id');
    }
}
