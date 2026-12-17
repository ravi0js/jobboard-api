<?php

namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Job extends Model
{
    use HasFactory;
    protected $fillable = [
        'category_id', 'title','description','location','type','salary_min','salary_max','status','expires_at'];

    protected $casts = ['expires_at' => 'datetime'];

    /** Jobs that still accept applications. */
    public function scopeOpen($query)
    {
        return $query->where('status', 'open')
                     ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function isOpen(): bool
    {
        return $this->status === 'open'
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function employer()
    {
        return $this->belongsTo(User::class,'user_id');
    }
    public function category()
    {
        return $this->belongsTo(Category::class);
    }
    public function applications()
    {
        return $this->hasMany(JobApplication::class);
    }
}
