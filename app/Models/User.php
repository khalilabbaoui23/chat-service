<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Relation: L'utilisateur est créateur de plusieurs conversations.
     */
    public function createdConversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'created_by');
    }

    /**
     * Relation: L'utilisateur participe à plusieurs conversations.
     */
    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(
            Conversation::class,
            'conversation_participants',
            'user_id',
            'conversation_id'
        )->withPivot(['role', 'last_read_at', 'unread_count', 'joined_at'])
         ->withTimestamps()
         ->orderBy('updated_at', 'desc');
    }

    /**
     * Relation: L'utilisateur a envoyé plusieurs messages.
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * Obtenir toutes les conversations de l'utilisateur avec le dernier message.
     */
    public function conversationsWithLastMessage()
    {
        return $this->conversations()
            ->with('lastMessage.user', 'participants.user')
            ->get();
    }

    /**
     * Obtenir les conversations directes avec un autre utilisateur.
     */
    public function directConversationWith(User $otherUser, string $appId = 'default'): ?Conversation
    {
        return $this->conversations()
            ->where('type', 'direct')
            ->where('app_id', $appId)
            ->whereHas('participants', function ($query) use ($otherUser) {
                $query->where('user_id', $otherUser->id);
            })
            ->first();
    }

    /**
     * Créer ou récupérer une conversation directe avec un autre utilisateur.
     */
    public function getOrCreateDirectConversationWith(User $otherUser, string $appId = 'default'): Conversation
    {
        $conversation = $this->directConversationWith($otherUser);

        if ($conversation) {
            return $conversation;
        }

        $conversation = Conversation::create([
            'type' => 'direct',
            'created_by' => $this->id,
            'status' => 'active',
            'app_id' => $appId,
        ]);

        $conversation->participants()->createMany([
            [
                'user_id' => $this->id,
                'role' => 'owner',
            ],
            [
                'user_id' => $otherUser->id,
                'role' => 'member',
            ],
        ]);

        return $conversation->load('participants');
    }

    /**
     * Obtenir le nombre total de messages non lus.
     */
    public function getTotalUnreadCountAttribute(): int
    {
        return $this->conversations()->sum('unread_count') ?? 0;
    }

    /**
     * Scope: Rechercher par nom ou email.
     */
    public function scopeSearch($query, string $term)
    {
        return $query->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%");
    }
}
