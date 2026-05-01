<x-filament::widget>
    <x-filament::card>
        <div class="space-y-4">
            <!-- Header del widget -->
            <div class="flex items-center justify-between">
                <div class="flex items-center space-x-2">
                    <x-heroicon-o-bell class="w-5 h-5 text-gray-500" />
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-white">
                        Notificaciones y Alertas
                    </h3>
                    @if($this->getViewData()['totalCount'] > 0)
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300">
                            {{ $this->getViewData()['totalCount'] }}
                        </span>
                    @endif
                </div>
                
                <!-- Indicadores de resumen -->
                <div class="flex items-center space-x-2">
                    @if($this->getViewData()['criticalCount'] > 0)
                        <div class="flex items-center space-x-1">
                            <div class="w-2 h-2 bg-red-500 rounded-full animate-pulse"></div>
                            <span class="text-xs text-red-600 font-medium">{{ $this->getViewData()['criticalCount'] }} Críticas</span>
                        </div>
                    @endif
                    
                    @if($this->getViewData()['warningCount'] > 0)
                        <div class="flex items-center space-x-1">
                            <div class="w-2 h-2 bg-yellow-500 rounded-full"></div>
                            <span class="text-xs text-yellow-600 font-medium">{{ $this->getViewData()['warningCount'] }} Advertencias</span>
                        </div>
                    @endif
                    
                    @if($this->getViewData()['userConfig']['auto_refresh'])
                        <div class="flex items-center space-x-1" title="Actualización automática activada">
                            <x-heroicon-s-arrow-path class="w-3 h-3 text-green-500 animate-spin" />
                            <span class="text-xs text-green-600">Auto</span>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Lista de notificaciones -->
            <div class="space-y-3 max-h-80 overflow-y-auto">
                @forelse($this->getViewData()['notifications'] as $notification)
                    <div 
                        class="notification-item p-3 rounded-lg border transition-all duration-200 hover:shadow-md
                            {{ $notification['level'] === 'critical' ? 'bg-red-50 border-red-200 dark:bg-red-900/20 dark:border-red-800' : '' }}
                            {{ $notification['level'] === 'warning' ? 'bg-yellow-50 border-yellow-200 dark:bg-yellow-900/20 dark:border-yellow-800' : '' }}
                            {{ $notification['level'] === 'info' ? 'bg-blue-50 border-blue-200 dark:bg-blue-900/20 dark:border-blue-800' : '' }}
                            {{ $notification['level'] === 'success' ? 'bg-green-50 border-green-200 dark:bg-green-900/20 dark:border-green-800' : '' }}"
                        x-data="{ dismissed: false }"
                        x-show="!dismissed"
                        x-transition:leave="transition ease-in duration-300"
                        x-transition:leave-start="opacity-100 transform scale-100"
                        x-transition:leave-end="opacity-0 transform scale-95"
                        data-notification-id="{{ $notification['id'] }}"
                    >
                        <div class="flex items-start space-x-3">
                            <!-- Icono -->
                            <div class="flex-shrink-0 mt-1">
                                @if($notification['icon'])
                                    @svg($notification['icon'], 'w-5 h-5', [
                                        'class' => match($notification['level']) {
                                            'critical' => 'text-red-500',
                                            'warning' => 'text-yellow-500',
                                            'info' => 'text-blue-500',
                                            'success' => 'text-green-500',
                                            default => 'text-gray-500'
                                        }
                                    ])
                                @else
                                    <div class="w-5 h-5 rounded-full {{ match($notification['level']) {
                                        'critical' => 'bg-red-500',
                                        'warning' => 'bg-yellow-500',
                                        'info' => 'bg-blue-500',
                                        'success' => 'bg-green-500',
                                        default => 'bg-gray-500'
                                    } }}"></div>
                                @endif
                            </div>

                            <!-- Contenido -->
                            <div class="flex-1 min-w-0">
                                <div class="flex items-start justify-between">
                                    <div class="flex-1">
                                        <h4 class="text-sm font-medium text-gray-900 dark:text-white">
                                            {{ $notification['title'] }}
                                        </h4>
                                        <p class="mt-1 text-xs text-gray-600 dark:text-gray-300 leading-relaxed">
                                            {{ $notification['message'] }}
                                        </p>
                                        <div class="mt-2 flex items-center justify-between">
                                            <span class="text-xs text-gray-500 dark:text-gray-400">
                                                {{ $notification['created_at']->diffForHumans() }}
                                            </span>
                                            
                                            <!-- Badge del tipo -->
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium
                                                {{ match($notification['level']) {
                                                    'critical' => 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300',
                                                    'warning' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-300',
                                                    'info' => 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300',
                                                    'success' => 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300',
                                                    default => 'bg-gray-100 text-gray-800 dark:bg-gray-900 dark:text-gray-300'
                                                } }}">
                                                {{ ucfirst($notification['type']) }}
                                            </span>
                                        </div>

                                        <!-- Botón de acción si existe -->
                                        @if(isset($notification['action']))
                                            <div class="mt-2">
                                                <a 
                                                    href="{{ $notification['action']['url'] }}"
                                                    class="inline-flex items-center px-2.5 py-1.5 border border-transparent text-xs font-medium rounded text-white bg-gray-600 hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors"
                                                >
                                                    {{ $notification['action']['label'] }}
                                                </a>
                                            </div>
                                        @endif
                                    </div>

                                    <!-- Botón de cerrar -->
                                    <button 
                                        type="button"
                                        class="ml-2 flex-shrink-0 p-1 rounded-md text-gray-400 hover:text-gray-600 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-500 transition-colors"
                                        @click="dismissed = true; $wire.dismissNotification('{{ $notification['id'] }}')"
                                        title="Descartar notificación"
                                    >
                                        <x-heroicon-s-x-mark class="w-4 h-4" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <!-- Estado vacío -->
                    <div class="text-center py-8">
                        <x-heroicon-o-bell-slash class="mx-auto h-12 w-12 text-gray-400" />
                        <h3 class="mt-2 text-sm font-medium text-gray-900 dark:text-white">Sin notificaciones</h3>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            No hay alertas pendientes en este momento.
                        </p>
                    </div>
                @endforelse
            </div>

            <!-- Footer con configuración del usuario -->
            @if($this->getViewData()['totalCount'] > 0)
                <div class="border-t pt-3 mt-4">
                    <div class="flex items-center justify-between text-xs text-gray-500 dark:text-gray-400">
                        <div class="flex items-center space-x-2">
                            <span>Mostrando {{ count($this->getViewData()['notifications']) }}</span>
                            @if($this->getViewData()['userConfig']['max_notifications'] < 50)
                                <span>de máximo {{ $this->getViewData()['userConfig']['max_notifications'] }}</span>
                            @endif
                        </div>
                        
                        <div class="flex items-center space-x-2">
                            @if($this->getViewData()['userConfig']['auto_refresh'])
                                <span class="flex items-center space-x-1">
                                    <div class="w-1.5 h-1.5 bg-green-500 rounded-full"></div>
                                    <span>Actualización: {{ $this->getViewData()['userConfig']['polling_interval'] ?? '30s' }}</span>
                                </span>
                            @else
                                <span class="flex items-center space-x-1">
                                    <div class="w-1.5 h-1.5 bg-gray-400 rounded-full"></div>
                                    <span>Manual</span>
                                </span>
                            @endif
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </x-filament::card>

    <!-- Estilos y scripts adicionales -->
    <style>
        .notification-item:hover {
            transform: translateX(2px);
        }
        
        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .notification-item {
            animation: slideIn 0.3s ease-out;
        }
        
        /* Scrollbar personalizado para la lista */
        .space-y-3::-webkit-scrollbar {
            width: 4px;
        }
        
        .space-y-3::-webkit-scrollbar-track {
            background: transparent;
        }
        
        .space-y-3::-webkit-scrollbar-thumb {
            background: rgba(156, 163, 175, 0.5);
            border-radius: 2px;
        }
        
        .space-y-3::-webkit-scrollbar-thumb:hover {
            background: rgba(156, 163, 175, 0.7);
        }
    </style>

    <!-- JavaScript para interacciones adicionales -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Manejar sonidos de notificación (opcional)
            window.addEventListener('notification-received', function(event) {
                if (event.detail.level === 'critical') {
                    // Reproducir sonido de alerta crítica si está habilitado
                    console.log('Critical notification received');
                }
            });

            // Manejar dismissal de notificaciones
            window.addEventListener('notification-dismissed', function(event) {
                const notificationId = event.detail;
                const element = document.querySelector(`[data-notification-id="${notificationId}"]`);
                if (element) {
                    element.style.opacity = '0';
                    element.style.transform = 'translateX(-100%)';
                    setTimeout(() => {
                        element.remove();
                    }, 300);
                }
            });
        });
    </script>
</x-filament::widget>