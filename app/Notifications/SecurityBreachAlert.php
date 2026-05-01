<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Messages\SlackMessage;
use Illuminate\Notifications\Notification;
use Carbon\Carbon;

class SecurityBreachAlert extends Notification implements ShouldQueue
{
    use Queueable;
    
    public array $logData;
    public string $alertType;
    public int $severity;
    public array $additionalData;

    /**
     * Create a new notification instance.
     */
    public function __construct(
        array $logData,
        string $alertType = 'access_denied',
        int $severity = 1,
        array $additionalData = []
    ) {
        $this->logData = $logData;
        $this->alertType = $alertType;
        $this->severity = $severity;
        $this->additionalData = $additionalData;
        
        // Queue configuration based on severity
        if ($severity >= 3) {
            $this->onQueue('high-priority');
        } elseif ($severity >= 2) {
            $this->onQueue('medium-priority');
        } else {
            $this->onQueue('low-priority');
        }
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['mail'];
        
        // Add Slack for high severity alerts
        if ($this->severity >= 2) {
            $channels[] = 'slack';
        }
        
        // Add database for audit trail
        $channels[] = 'database';
        
        return $channels;
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $subject = $this->getEmailSubject();
        $message = new MailMessage();
        
        $message->subject($subject)
                ->greeting('🚨 Alerta de Seguridad')
                ->level($this->getMailLevel())
                ->line($this->getAlertDescription())
                ->line('')
                ->line('**Detalles del Incidente:**')
                ->line('• **Tenant:** ' . ($this->logData['tenant_id'] ?? 'N/A'))
                ->line('• **Usuario:** ' . ($this->logData['user_email'] ?? 'N/A'))
                ->line('• **IP:** ' . ($this->logData['request_ip'] ?? 'N/A'))
                ->line('• **Ruta:** ' . ($this->logData['request_path'] ?? 'N/A'))
                ->line('• **Método:** ' . ($this->logData['request_method'] ?? 'N/A'))
                ->line('• **Fecha:** ' . ($this->logData['timestamp'] ?? Carbon::now()->format('d/m/Y H:i:s')))
                ->line('');
                
        // Add specific details based on alert type
        if ($this->alertType === 'multiple_failed_attempts') {
            $message->line('**Detalles Adicionales:**')
                   ->line('• **Intentos Fallidos:** ' . ($this->additionalData['failed_attempts'] ?? 'N/A'))
                   ->line('• **Período:** ' . ($this->additionalData['time_window'] ?? 'N/A'))
                   ->line('');
        }
        
        if ($this->alertType === 'suspicious_activity') {
            $message->line('**Actividad Sospechosa Detectada:**')
                   ->line('• **Tipo:** ' . ($this->additionalData['suspicious_type'] ?? 'N/A'))
                   ->line('• **Patrón:** ' . ($this->additionalData['pattern'] ?? 'N/A'))
                   ->line('');
        }
        
        $message->line('**User Agent:**')
                ->line($this->logData['user_agent'] ?? 'N/A')
                ->line('')
                ->line('**Acciones Recomendadas:**')
                ->line($this->getRecommendedActions())
                ->action('Ver Dashboard de Seguridad', $this->getDashboardUrl())
                ->line('')
                ->line('Este es un mensaje automático del Sistema de Seguridad ERP Multi-Tenant.');
                
        return $message;
    }
    
    /**
     * Get the Slack representation of the notification.
     */
    public function toSlack(object $notifiable): SlackMessage
    {
        $color = $this->getSlackColor();
        $emoji = $this->getAlertEmoji();
        
        return (new SlackMessage)
            ->content("{$emoji} **Alerta de Seguridad - Nivel {$this->severity}**")
            ->attachment(function ($attachment) use ($color) {
                $attachment->title($this->getAlertDescription())
                          ->color($color)
                          ->fields([
                              'Tenant' => $this->logData['tenant_id'] ?? 'N/A',
                              'Usuario' => $this->logData['user_email'] ?? 'N/A',
                              'IP' => $this->logData['request_ip'] ?? 'N/A',
                              'Ruta' => $this->logData['request_path'] ?? 'N/A',
                              'Hora' => $this->logData['timestamp'] ?? Carbon::now()->format('H:i:s'),
                          ])
                          ->action('Ver Dashboard', $this->getDashboardUrl())
                          ->footer('Sistema ERP Multi-Tenant')
                          ->timestamp(Carbon::now());
            });
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'alert_type' => $this->alertType,
            'severity' => $this->severity,
            'tenant_id' => $this->logData['tenant_id'] ?? null,
            'user_email' => $this->logData['user_email'] ?? null,
            'request_ip' => $this->logData['request_ip'] ?? null,
            'request_path' => $this->logData['request_path'] ?? null,
            'request_method' => $this->logData['request_method'] ?? null,
            'result' => $this->logData['result'] ?? null,
            'reason' => $this->logData['reason'] ?? null,
            'user_agent' => $this->logData['user_agent'] ?? null,
            'occurred_at' => $this->logData['timestamp'] ?? Carbon::now()->toISOString(),
            'additional_data' => $this->additionalData,
            'description' => $this->getAlertDescription(),
            'recommended_actions' => $this->getRecommendedActions(),
        ];
    }
    
    /**
     * Get email subject based on alert type and severity
     */
    protected function getEmailSubject(): string
    {
        $severityText = match($this->severity) {
            1 => 'BAJA',
            2 => 'MEDIA', 
            3 => 'ALTA',
            4 => 'CRÍTICA',
            default => 'DESCONOCIDA'
        };
        
        $tenant = $this->logData['tenant_id'] ?? 'UNKNOWN';
        
        return "[SEGURIDAD-{$severityText}] Alerta en Tenant {$tenant} - {$this->getAlertDescription()}";
    }
    
    /**
     * Get alert description based on type
     */
    protected function getAlertDescription(): string
    {
        return match($this->alertType) {
            'access_denied' => 'Acceso Denegado por Permisos Insuficientes',
            'multiple_failed_attempts' => 'Múltiples Intentos de Acceso Fallidos',
            'suspicious_activity' => 'Actividad Sospechosa Detectada',
            'brute_force' => 'Posible Ataque de Fuerza Bruta',
            'privilege_escalation' => 'Intento de Escalada de Privilegios',
            'unusual_access_pattern' => 'Patrón de Acceso Inusual',
            'rate_limit_exceeded' => 'Límite de Velocidad Excedido',
            default => 'Actividad de Seguridad Detectada'
        };
    }
    
    /**
     * Get recommended actions based on alert type
     */
    protected function getRecommendedActions(): string
    {
        return match($this->alertType) {
            'access_denied' => '• Verificar permisos del usuario\n• Revisar roles asignados\n• Validar intencionalidad del acceso',
            'multiple_failed_attempts' => '• Considerar bloqueo temporal del usuario\n• Verificar credenciales\n• Revisar actividad reciente del usuario',
            'suspicious_activity' => '• Investigar actividad del usuario\n• Revisar logs detallados\n• Considerar suspensión temporal',
            'brute_force' => '• Bloquear IP inmediatamente\n• Fortalecer autenticación\n• Revisar logs de acceso',
            'privilege_escalation' => '• Revisar cambios de permisos recientes\n• Auditar roles del usuario\n• Investigar origen del intento',
            'rate_limit_exceeded' => '• Monitorear comportamiento del usuario\n• Considerar ajustar límites\n• Verificar si es uso legítimo',
            default => '• Revisar logs de seguridad\n• Monitorear actividad continua\n• Considerar acciones correctivas'
        };
    }
    
    /**
     * Get mail level for styling
     */
    protected function getMailLevel(): string
    {
        return match($this->severity) {
            1 => 'info',
            2 => 'warning',
            3 => 'error',
            4 => 'error',
            default => 'info'
        };
    }
    
    /**
     * Get Slack color
     */
    protected function getSlackColor(): string
    {
        return match($this->severity) {
            1 => '#36a3f7', // Blue
            2 => '#f39c12', // Orange
            3 => '#e74c3c', // Red
            4 => '#8e44ad', // Purple
            default => '#95a5a6' // Gray
        };
    }
    
    /**
     * Get alert emoji
     */
    protected function getAlertEmoji(): string
    {
        return match($this->severity) {
            1 => '🔵',
            2 => '🟡',
            3 => '🔴',
            4 => '🟣',
            default => '⚪'
        };
    }
    
    /**
     * Get dashboard URL
     */
    protected function getDashboardUrl(): string
    {
        return config('app.url') . '/admin/tenant-access-logs';
    }
}
