<?php

namespace App\Services;

/** The AI provider is rate limited, out of quota or temporarily down (safe to retry later or on the other provider). */
class ChatbotBusyException extends \RuntimeException
{
}
