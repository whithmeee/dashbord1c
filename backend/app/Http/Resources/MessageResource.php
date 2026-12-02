<?php

namespace App\Http\Resources;

use App\Models\Message;
use App\Support\ProviderNeutralText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MessageResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $widget = $this->widget ?? [];
        unset($widget['chat_report']);

        return [
            'id' => $this->id,
            'chat_id' => $this->chat_id,
            'integration_id' => $this->integration_id,
            'role' => $this->role,
            'content' => $this->role === Message::ROLE_ASSISTANT
                ? ProviderNeutralText::sanitize($this->content)
                : $this->content,
            'widget' => $widget === [] ? null : $widget,
            'created_at' => $this->created_at,
        ];
    }
}
