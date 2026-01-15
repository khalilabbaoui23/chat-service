<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ConversationParticipant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class BroadcastingController extends Controller
{
    /**
     * Authenticate request for channel access.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function authenticate(Request $request): JsonResponse
    {
        $channelName = $request->input('channel_name');
        $socketId = $request->input('socket_id');
        $user = $request->user();

        Log::info('[Broadcasting Auth] Request received', [
            'channel_name' => $channelName,
            'socket_id' => $socketId,
            'user_id' => $user ? $user->id : null,
        ]);

        if (!$channelName || !$socketId) {
            Log::warning('[Broadcasting Auth] Missing channel_name or socket_id');
            return response()->json([
                'error' => 'Missing channel_name or socket_id',
            ], 400);
        }

        if (!$user) {
            Log::warning('[Broadcasting Auth] User not authenticated');
            return response()->json([
                'error' => 'User not authenticated',
            ], 401);
        }

        // Parse channel name: private-conversation.{conversationId}.{appId}
        if (preg_match('/^private-conversation\.(\d+)\.(.+)$/', $channelName, $matches)) {
            $conversationId = (int) $matches[1];
            $appId = $matches[2];

            Log::info('[Broadcasting Auth] Parsed channel', [
                'conversation_id' => $conversationId,
                'app_id' => $appId,
            ]);

            // Check if user is participant of this conversation
            $isParticipant = ConversationParticipant::where('conversation_id', $conversationId)
                ->where('user_id', $user->id)
                ->exists();

            if (!$isParticipant) {
                Log::warning('[Broadcasting Auth] User is not participant', [
                    'user_id' => $user->id,
                    'conversation_id' => $conversationId,
                ]);
                return response()->json([
                    'error' => 'You are not authorized to access this channel',
                ], 403);
            }

            Log::info('[Broadcasting Auth] User is authorized');
        }

        // Generate Pusher-compatible auth signature
        try {
            $key = config('reverb.apps.apps.0.key', env('REVERB_APP_KEY', 'iuvcjjlml7xkwbdfaxo3'));
            $secret = config('reverb.apps.apps.0.secret', env('REVERB_APP_SECRET', 'iuvcjjlml7xkwbdfaxo3'));

            // For private channels, we need to generate a signature
            $stringToSign = $socketId . ':' . $channelName;
            $signature = hash_hmac('sha256', $stringToSign, $secret);
            $auth = $key . ':' . $signature;

            Log::info('[Broadcasting Auth] Auth signature generated successfully');

            return response()->json([
                'auth' => $auth,
            ]);
        } catch (\Exception $e) {
            Log::error('[Broadcasting Auth] Error generating signature', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'error' => 'Authentication failed: ' . $e->getMessage(),
            ], 500);
        }
    }
}
