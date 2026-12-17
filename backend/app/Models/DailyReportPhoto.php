<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganisation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

class DailyReportPhoto extends Model
{
    use BelongsToOrganisation;

    protected $fillable = ['organisation_id', 'daily_report_id', 'path', 'caption', 'size', 'uploaded_by'];

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'caption' => $this->caption,
            // Photos sit in private storage; the app gets a link that works for 2 hours.
            'url' => URL::temporarySignedRoute('photos.file', now()->addHours(2), ['photo' => $this->id]),
        ];
    }
}
