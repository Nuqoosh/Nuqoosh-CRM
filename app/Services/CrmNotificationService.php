<?php

namespace App\Services;

use App\Models\CrmNotification;
use App\Models\User;

class CrmNotificationService
{
    public function send(User|int $user, string $type, string $title, ?string $message = null, ?string $actionUrl = null, array $data = [], ?int $companyId = null): CrmNotification
    {
        $userId = $user instanceof User ? $user->id : $user;
        return CrmNotification::create([
            'user_id' => $userId,
            'company_id' => $companyId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'action_url' => $actionUrl,
            'data' => $data ?: null,
        ]);
    }

    public function sendMany(iterable $users, string $type, string $title, ?string $message = null, ?string $actionUrl = null, array $data = [], ?int $companyId = null): void
    {
        foreach ($users as $user) $this->send($user, $type, $title, $message, $actionUrl, $data, $companyId);
    }
}
