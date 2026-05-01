<div class="space-y-6">
    <!-- Información Básica -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <x-filament::section>
            <x-slot name="heading">
                Información General
            </x-slot>
            
            <div class="space-y-4">
                <div class="flex justify-between">
                    <span class="font-medium text-gray-500">Fecha/Hora:</span>
                    <span class="text-gray-900">{{ $record->occurred_at?->format('d/m/Y H:i:s') ?? 'N/A' }}</span>
                </div>
                
                <div class="flex justify-between">
                    <span class="font-medium text-gray-500">Estado:</span>
                    <x-filament::badge 
                        :color="$record->success ? 'success' : 'danger'"
                        class="text-sm"
                    >
                        {{ $record->success ? 'Exitoso' : 'Fallido' }}
                    </x-filament::badge>
                </div>
                
                <div class="flex justify-between">
                    <span class="font-medium text-gray-500">Resultado:</span>
                    <x-filament::badge 
                        :color="$record->getResultBadgeClass()"
                        class="text-sm"
                    >
                        {{ $record->result }}
                    </x-filament::badge>
                </div>
                
                @if($record->reason)
                <div class="flex justify-between">
                    <span class="font-medium text-gray-500">Razón:</span>
                    <span class="text-gray-900">{{ $record->reason }}</span>
                </div>
                @endif
                
                <div class="flex justify-between">
                    <span class="font-medium text-gray-500">Tenant:</span>
                    <span class="text-gray-900 font-mono">{{ $record->tenant_id }}</span>
                </div>
                
                <div class="flex justify-between">
                    <span class="font-medium text-gray-500">Tiempo Procesamiento:</span>
                    <span class="text-gray-900">{{ $record->getFormattedDuration() }}</span>
                </div>
            </div>
        </x-filament::section>
        
        <x-filament::section>
            <x-slot name="heading">
                Usuario
            </x-slot>
            
            <div class="space-y-4">
                @if($record->user_email)
                <div class="flex justify-between">
                    <span class="font-medium text-gray-500">Email:</span>
                    <span class="text-gray-900">{{ $record->user_email }}</span>
                </div>
                @endif
                
                @if($record->user_id)
                <div class="flex justify-between">
                    <span class="font-medium text-gray-500">User ID:</span>
                    <span class="text-gray-900 font-mono">{{ $record->user_id }}</span>
                </div>
                @endif
                
                @if($record->user_roles && count($record->user_roles) > 0)
                <div class="flex justify-between">
                    <span class="font-medium text-gray-500">Roles:</span>
                    <div class="flex flex-wrap gap-1">
                        @foreach($record->user_roles as $role)
                            <x-filament::badge color="info" class="text-xs">
                                {{ $role }}
                            </x-filament::badge>
                        @endforeach
                    </div>
                </div>
                @endif
                
                @if($record->session_id)
                <div class="flex justify-between">
                    <span class="font-medium text-gray-500">Sesión:</span>
                    <span class="text-gray-900 font-mono text-sm">{{ Str::limit($record->session_id, 20) }}</span>
                </div>
                @endif
            </div>
        </x-filament::section>
    </div>
    
    <!-- Información de Request -->
    <x-filament::section>
        <x-slot name="heading">
            Detalles del Request
        </x-slot>
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="space-y-4">
                <div class="flex justify-between">
                    <span class="font-medium text-gray-500">Método:</span>
                    <x-filament::badge 
                        :color="match($record->request_method) {
                            'GET' => 'success',
                            'POST' => 'primary',
                            'PUT', 'PATCH' => 'warning',
                            'DELETE' => 'danger',
                            default => 'gray'
                        }"
                    >
                        {{ $record->request_method }}
                    </x-filament::badge>
                </div>
                
                <div class="flex justify-between">
                    <span class="font-medium text-gray-500">Ruta:</span>
                    <span class="text-gray-900 font-mono text-sm">{{ $record->request_path }}</span>
                </div>
                
                @if($record->route_name)
                <div class="flex justify-between">
                    <span class="font-medium text-gray-500">Nombre Ruta:</span>
                    <span class="text-gray-900 font-mono text-sm">{{ $record->route_name }}</span>
                </div>
                @endif
                
                @if($record->request_url)
                <div class="flex justify-between">
                    <span class="font-medium text-gray-500">URL Completa:</span>
                    <span class="text-gray-900 font-mono text-sm break-all">{{ Str::limit($record->request_url, 60) }}</span>
                </div>
                @endif
            </div>
            
            <div class="space-y-4">
                <div class="flex justify-between">
                    <span class="font-medium text-gray-500">IP Cliente:</span>
                    <span class="text-gray-900 font-mono">{{ $record->request_ip }}</span>
                </div>
                
                @if($record->user_agent)
                <div class="flex flex-col space-y-1">
                    <span class="font-medium text-gray-500">User Agent:</span>
                    <span class="text-gray-900 text-sm break-all">{{ $record->user_agent }}</span>
                </div>
                @endif
            </div>
        </div>
        
        @if($record->route_parameters && count($record->route_parameters) > 0)
        <div class="mt-4">
            <h4 class="font-medium text-gray-500 mb-2">Parámetros de Ruta:</h4>
            <div class="bg-gray-50 rounded-lg p-3">
                <pre class="text-sm text-gray-800">{{ json_encode($record->route_parameters, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
            </div>
        </div>
        @endif
    </x-filament::section>
    
    <!-- Permisos y Roles Requeridos -->
    @if($record->required_permissions || $record->required_roles)
    <x-filament::section>
        <x-slot name="heading">
            Permisos y Roles
        </x-slot>
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            @if($record->required_permissions && count($record->required_permissions) > 0)
            <div>
                <h4 class="font-medium text-gray-500 mb-2">Permisos Requeridos:</h4>
                <div class="flex flex-wrap gap-1">
                    @foreach($record->required_permissions as $permission)
                        <x-filament::badge color="warning" class="text-xs">
                            {{ $permission }}
                        </x-filament::badge>
                    @endforeach
                </div>
            </div>
            @endif
            
            @if($record->required_roles && count($record->required_roles) > 0)
            <div>
                <h4 class="font-medium text-gray-500 mb-2">Roles Requeridos:</h4>
                <div class="flex flex-wrap gap-1">
                    @foreach($record->required_roles as $role)
                        <x-filament::badge color="warning" class="text-xs">
                            {{ $role }}
                        </x-filament::badge>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
        
        @if($record->user_permissions && count($record->user_permissions) > 0)
        <div class="mt-4">
            <h4 class="font-medium text-gray-500 mb-2">Permisos del Usuario:</h4>
            <div class="flex flex-wrap gap-1 max-h-32 overflow-y-auto">
                @foreach($record->user_permissions as $permission)
                    <x-filament::badge color="info" class="text-xs">
                        {{ $permission }}
                    </x-filament::badge>
                @endforeach
            </div>
        </div>
        @endif
    </x-filament::section>
    @endif
    
    <!-- Datos Adicionales -->
    @if($record->additional_data && count($record->additional_data) > 0)
    <x-filament::section>
        <x-slot name="heading">
            Información Técnica
        </x-slot>
        
        <div class="bg-gray-50 rounded-lg p-4">
            <pre class="text-sm text-gray-800 overflow-x-auto">{{ json_encode($record->additional_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
        </div>
    </x-filament::section>
    @endif
    
    <!-- Metadatos -->
    <x-filament::section>
        <x-slot name="heading">
            Metadatos
        </x-slot>
        
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
            <div>
                <span class="font-medium text-gray-500">Creado:</span>
                <div class="text-gray-900">{{ $record->created_at?->format('d/m/Y H:i:s') ?? 'N/A' }}</div>
            </div>
            
            <div>
                <span class="font-medium text-gray-500">ID Registro:</span>
                <div class="text-gray-900 font-mono">{{ $record->id }}</div>
            </div>
            
            @if($record->tenant_database)
            <div>
                <span class="font-medium text-gray-500">BD Tenant:</span>
                <div class="text-gray-900 font-mono">{{ $record->tenant_database }}</div>
            </div>
            @endif
            
            <div>
                <span class="font-medium text-gray-500">Timestamp:</span>
                <div class="text-gray-900 font-mono text-xs">{{ $record->occurred_at?->timestamp ?? 'N/A' }}</div>
            </div>
        </div>
    </x-filament::section>
</div>