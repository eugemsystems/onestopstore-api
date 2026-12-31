<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Handover extends Model
{
    public const CATEGORIES = [
        'order_follow_up' => 'Order follow-up',
        'sales_enquiry' => 'Sales enquiries',
        'other' => 'Other (not orders)',
    ];

    protected $fillable = [
        'category', 'status', 'is_urgent', 'phone', 'customer_name', 'summary', 'details',
        'conversation', 'order_number', 'agent_name', 'extra', 'created_by_id', 'attended_by_id',
        'attended_at', 'attended_note', 'customer_reply', 'reply_version', 'reply_by_id', 'reply_at',
        'reply_delivered_at',
    ];

    protected $casts = [
        'is_urgent' => 'boolean',
        'order_number' => 'integer',
        'extra' => 'array',
        'attended_at' => 'datetime',
        'reply_version' => 'integer',
        'reply_at' => 'datetime',
        'reply_delivered_at' => 'datetime',
    ];

    /** Admins see every bot's handovers; everyone else only those from bots signed in as them. */
    public static function seesAll(?User $user): bool
    {
        return (bool) $user?->hasRole('admin');
    }

    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return static::seesAll($user) ? $query : $query->where('created_by_id', $user?->id ?? 0);
    }

    public function isVisibleTo(?User $user): bool
    {
        return static::seesAll($user) || ($user && (int) $this->created_by_id === (int) $user->id);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id')->withTrashed();
    }

    /** The name the bot gave itself, else the account it is signed in as. */
    public function agentLabel(): string
    {
        return $this->agent_name ?: ($this->createdBy->name ?? 'Unknown bot');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'open');
    }

    public function attendedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attended_by_id')->withTrashed();
    }

    public function replyBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reply_by_id')->withTrashed();
    }

    /** A reply the bot has not yet passed on. */
    public function scopeReplyPending(Builder $query): Builder
    {
        return $query->whereNotNull('customer_reply')->whereNull('reply_delivered_at');
    }

    /** Stores what the bot should tell the customer; it is pending until the bot confirms. */
    public function setReply(string $text, User $by): void
    {
        $this->update([
            'customer_reply' => $text,
            'reply_version' => $this->reply_version + 1,
            'reply_by_id' => $by->id,
            'reply_at' => now(),
            'reply_delivered_at' => null,
        ]);
    }

    /** The shape the MCP tools return. */
    public function toBot(): array
    {
        return [
            'handover_id' => $this->id,
            'category' => $this->category,
            'status' => $this->status,
            'urgent' => $this->is_urgent,
            'phone' => $this->phone,
            'customer_name' => $this->customer_name,
            'summary' => $this->summary,
            'order_number' => $this->order_number,
            'agent_name' => $this->agent_name,
            'received_at' => $this->created_at?->toIso8601String(),
            'attended_at' => $this->attended_at?->toIso8601String(),
            'attended_note' => $this->attended_note,
            'customer_reply' => $this->customer_reply,
            'reply_version' => $this->reply_version,
            'reply_delivered_at' => $this->reply_delivered_at?->toIso8601String(),
        ];
    }
}
