<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SyncOrderItemStatusToCrm implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $timeout = 30;
    public $backoff = [10, 30, 60];

    protected $orderId;
    protected $productId;
    protected $variationId;
    protected $itemStatus;
    protected $cancellationReason;
    protected $eta;
    protected $deliveryOptionId;

    /**
     * Create a new job instance.
     */
    public function __construct(
        int $orderId,
        int $productId,
        ?int $variationId,
        string $itemStatus,
        ?string $cancellationReason,
        ?string $eta,
        ?int $deliveryOptionId = null
    ) {
        $this->orderId = $orderId;
        $this->productId = $productId;
        $this->variationId = $variationId;
        $this->itemStatus = $itemStatus;
        $this->cancellationReason = $cancellationReason;
        $this->eta = $eta;
        $this->deliveryOptionId = $deliveryOptionId;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $crmBaseUrl = rtrim(config('services.crm.base_url'), '/');

        if (!$crmBaseUrl) {
            return;
        }

        $webhookPayload = [
            'order_id' => $this->orderId,
            'product_id' => $this->productId,
            'variation_id' => $this->variationId,
            'delivery_option_id' => $this->deliveryOptionId,
            'item_status' => $this->itemStatus,
            'cancellation_reason' => $this->cancellationReason,
            'eta' => $this->eta,
        ];

        try {;

            // Signed like the other CRM webhooks, so nobody else can change item statuses.
            $raw = json_encode($webhookPayload);
            $signature = hash_hmac('sha256', $raw, (string) config('services.crm.webhook_secret'));

            $response = Http::timeout(5)
                ->retry(2, 100)
                ->acceptJson()
                ->withHeaders(['X-Signature' => 'sha256=' . $signature])
                ->withBody($raw, 'application/json')
                ->post($crmBaseUrl . '/api/webhooks/order/item-status');

            if (!$response->successful()) {


                // Retry the job if it's not a client error (4xx)
                if ($response->status() >= 500) {
                    throw new \Exception('CRM returned server error: ' . $response->status());
                }
            }
        } catch (\Throwable $e) {


            // Re-throw to trigger retry mechanism
            throw $e;
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('CRM sync job failed after all retries', [
            'order_id' => $this->orderId,
            'product_id' => $this->productId,
            'error' => $exception->getMessage(),
        ]);
    }
}

