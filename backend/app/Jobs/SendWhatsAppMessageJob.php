<?php

namespace App\Jobs;

use App\Models\WaLog;
use App\Services\WhatsAppService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SendWhatsAppMessageJob implements ShouldQueue
{
    use Queueable;

    /**
     * Jumlah percobaan maksimal jika terjadi kegagalan jaringan sementara.
     */
    public int $tries = 3;

    /**
     * Batas waktu eksekusi job (detik).
     */
    public int $timeout = 30;

    /**
     * Jeda retry progresif (detik).
     */
    public array $backoff = [5, 15, 30];

    public function __construct(
        public string $phone,
        public string $message,
        public string $type = 'manual',
        public ?string $recipientName = null,
        public bool $bypassDisabled = false,
        public ?int $waLogId = null,
    ) {
        $this->onQueue('whatsapp');
    }

    /**
     * Eksekusi pengiriman WhatsApp secara non-blocking di worker antrean.
     */
    public function handle(): void
    {
        $isSync = !$this->job || $this->job->getConnectionName() === 'sync';

        // Jika circuit breaker terbuka dan masih ada sisa percobaan async, tunda 15 detik
        if (!$isSync && WhatsAppService::isCircuitOpen() && $this->attempts() < $this->tries) {
            if ($this->waLogId) {
                WaLog::where('id', $this->waLogId)->update([
                    'status' => 'pending',
                    'error_message' => 'Menunggu koneksi OpenWA pulih (percobaan ke-' . $this->attempts() . ').',
                ]);
            }
            $this->release(15);
            return;
        }

        $result = WhatsAppService::sendMessage(
            $this->phone,
            $this->message,
            $this->type,
            $this->recipientName,
            $this->bypassDisabled,
            $this->waLogId
        );

        // Retry otomatis bila terjadi error jaringan/5xx sementara dan bukan sync driver
        if (
            empty($result['success'])
            && !empty($result['transient'])
            && !$isSync
            && $this->attempts() < $this->tries
        ) {
            $delay = $this->backoff[$this->attempts() - 1] ?? 15;
            if ($this->waLogId) {
                WaLog::where('id', $this->waLogId)->update([
                    'status' => 'pending',
                    'error_message' => 'Antrean ulang otomatis (' . ($result['message'] ?? 'timeout') . ')',
                ]);
                Cache::forget('wa_logs_stats_summary');
            }
            $this->release($delay);
        }
    }

    /**
     * Pastikan status log tidak tertinggal di pending ketika seluruh percobaan gagal.
     */
    public function failed(\Throwable $e): void
    {
        Log::error('SendWhatsAppMessageJob failed permanently: ' . $e->getMessage(), [
            'wa_log_id' => $this->waLogId,
            'phone' => $this->phone,
            'type' => $this->type,
        ]);

        if ($this->waLogId) {
            $log = WaLog::find($this->waLogId);
            if ($log && $log->status === 'pending') {
                $log->update([
                    'status' => 'failed',
                    'response_code' => $log->response_code ?: 500,
                    'error_message' => substr($e->getMessage(), 0, 490),
                ]);
                Cache::forget('wa_logs_stats_summary');
            }
        }
    }
}
