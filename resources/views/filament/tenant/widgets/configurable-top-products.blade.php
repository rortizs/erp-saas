<x-filament::widget>
    <x-filament::card>
        <div class="space-y-4">
            <!-- Header con controles de filtrado -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between space-y-2 sm:space-y-0">
                <div class="flex items-center space-x-2">
                    <x-heroicon-o-star class="w-5 h-5 text-yellow-500" />
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-white">
                        Productos Destacados
                    </h3>
                </div>
                
                <!-- Controles de filtrado -->
                <div class="flex flex-wrap items-center gap-2">
                    <!-- Selector de período -->
                    @if($this->getViewData()['userConfig']['allow_time_range_filter'])
                        <select 
                            wire:change="updateTimeRange($event.target.value)"
                            class="border-gray-300 dark:border-gray-600 rounded-md shadow-sm text-sm focus:ring-indigo-500 focus:border-indigo-500"
                        >
                            @foreach($this->getViewData()['timeRanges'] as $value => $label)
                                <option value="{{ $value }}" {{ $this->getViewData()['currentTimeRange'] === $value ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    @endif

                    <!-- Selector de ordenamiento -->
                    @if($this->getViewData()['userConfig']['allow_sorting_options'])
                        <select 
                            wire:change="updateSortBy($event.target.value)"
                            class="border-gray-300 dark:border-gray-600 rounded-md shadow-sm text-sm focus:ring-indigo-500 focus:border-indigo-500"
                        >
                            @foreach($this->getViewData()['sortOptions'] as $value => $label)
                                <option value="{{ $value }}" {{ $this->getViewData()['currentSortBy'] === $value ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    @endif

                    <!-- Selector de categoría -->
                    @if($this->getViewData()['userConfig']['allow_category_filter'])
                        <select 
                            wire:change="updateCategory($event.target.value)"
                            class="border-gray-300 dark:border-gray-600 rounded-md shadow-sm text-sm focus:ring-indigo-500 focus:border-indigo-500"
                        >
                            @foreach($this->getViewData()['categories'] as $value => $label)
                                <option value="{{ $value }}" {{ $this->getViewData()['currentCategory'] === $value ? 'selected' : '' }}>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    @endif
                </div>
            </div>

            <!-- Lista de productos -->
            <div class="space-y-3">
                @forelse($this->getViewData()['products'] as $index => $product)
                    <div class="flex items-center p-3 rounded-lg border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors">
                        <!-- Número de posición -->
                        <div class="flex-shrink-0 mr-3">
                            <div class="w-8 h-8 rounded-full flex items-center justify-center text-sm font-bold
                                {{ $index === 0 ? 'bg-yellow-100 text-yellow-800' : '' }}
                                {{ $index === 1 ? 'bg-gray-100 text-gray-800' : '' }}
                                {{ $index === 2 ? 'bg-orange-100 text-orange-800' : '' }}
                                {{ $index > 2 ? 'bg-blue-100 text-blue-800' : '' }}">
                                {{ $index + 1 }}
                            </div>
                        </div>

                        <!-- Imagen del producto (placeholder) -->
                        <div class="flex-shrink-0 mr-3">
                            @if(isset($product['image_url']) && $product['image_url'])
                                <img src="{{ $product['image_url'] }}" alt="{{ $product['name'] }}" 
                                     class="w-12 h-12 rounded-lg object-cover">
                            @else
                                <div class="w-12 h-12 rounded-lg bg-gray-200 dark:bg-gray-600 flex items-center justify-center">
                                    <x-heroicon-o-photo class="w-6 h-6 text-gray-400" />
                                </div>
                            @endif
                        </div>

                        <!-- Información del producto -->
                        <div class="flex-1 min-w-0">
                            <div class="flex items-start justify-between">
                                <div class="flex-1">
                                    <h4 class="text-sm font-medium text-gray-900 dark:text-white truncate">
                                        {{ $product['name'] }}
                                    </h4>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">
                                        SKU: {{ $product['sku'] ?? 'N/A' }}
                                    </p>

                                    <!-- Métricas principales -->
                                    <div class="mt-2 flex flex-wrap items-center gap-3 text-xs">
                                        <!-- Cantidad vendida -->
                                        <div class="flex items-center space-x-1">
                                            <x-heroicon-o-shopping-cart class="w-3 h-3 text-gray-400" />
                                            <span class="text-gray-600 dark:text-gray-300">
                                                {{ number_format($product['total_sold']) }} vendidos
                                            </span>
                                        </div>

                                        <!-- Ingresos -->
                                        @if($this->getViewData()['userConfig']['show_revenue'])
                                            <div class="flex items-center space-x-1">
                                                <x-heroicon-o-currency-dollar class="w-3 h-3 text-green-500" />
                                                <span class="text-green-600 font-medium">
                                                    ${{ number_format($product['total_revenue'], 2) }}
                                                </span>
                                            </div>
                                        @endif

                                        <!-- Precio unitario -->
                                        @if($this->getViewData()['userConfig']['show_price'])
                                            <div class="flex items-center space-x-1">
                                                <x-heroicon-o-tag class="w-3 h-3 text-blue-500" />
                                                <span class="text-blue-600">
                                                    ${{ number_format($product['price'], 2) }}
                                                </span>
                                            </div>
                                        @endif

                                        <!-- Margen de ganancia -->
                                        @if($this->getViewData()['userConfig']['show_profit_margin'])
                                            <div class="flex items-center space-x-1">
                                                <x-heroicon-o-chart-bar class="w-3 h-3 text-purple-500" />
                                                <span class="text-purple-600">
                                                    {{ number_format($product['profit_margin'], 1) }}% margen
                                                </span>
                                            </div>
                                        @endif
                                    </div>

                                    <!-- Estado del stock -->
                                    @if($this->getViewData()['userConfig']['show_stock_status'])
                                        <div class="mt-2">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium
                                                {{ $product['stock_status'] === 'out_of_stock' ? 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300' : '' }}
                                                {{ $product['stock_status'] === 'low_stock' ? 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-300' : '' }}
                                                {{ $product['stock_status'] === 'medium_stock' ? 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300' : '' }}
                                                {{ $product['stock_status'] === 'in_stock' ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300' : '' }}">
                                                <div class="w-1.5 h-1.5 rounded-full mr-1.5
                                                    {{ $product['stock_status'] === 'out_of_stock' ? 'bg-red-500' : '' }}
                                                    {{ $product['stock_status'] === 'low_stock' ? 'bg-yellow-500' : '' }}
                                                    {{ $product['stock_status'] === 'medium_stock' ? 'bg-blue-500' : '' }}
                                                    {{ $product['stock_status'] === 'in_stock' ? 'bg-green-500' : '' }}">
                                                </div>
                                                Stock: {{ number_format($product['stock']) }}
                                            </span>
                                        </div>
                                    @endif
                                </div>

                                <!-- Indicadores de tendencia -->
                                <div class="flex-shrink-0 ml-2">
                                    @if($product['total_sold'] > 0)
                                        <!-- Trending up icon para productos con ventas -->
                                        <x-heroicon-s-arrow-trending-up class="w-5 h-5 text-green-500" />
                                    @else
                                        <!-- Trending down icon para productos sin ventas -->
                                        <x-heroicon-s-arrow-trending-down class="w-5 h-5 text-red-500" />
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <!-- Estado vacío -->
                    <div class="text-center py-8">
                        <x-heroicon-o-shopping-bag class="mx-auto h-12 w-12 text-gray-400" />
                        <h3 class="mt-2 text-sm font-medium text-gray-900 dark:text-white">No hay productos</h3>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            No se encontraron productos para el período seleccionado.
                        </p>
                    </div>
                @endforelse
            </div>

            <!-- Footer con resumen y configuración -->
            <div class="border-t pt-3 mt-4">
                <div class="flex items-center justify-between text-xs text-gray-500 dark:text-gray-400">
                    <div class="flex items-center space-x-3">
                        <span>Mostrando {{ count($this->getViewData()['products']) }} productos</span>
                        
                        @if($this->getViewData()['showEmpty'])
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300">
                                Incluye sin ventas
                            </span>
                        @endif
                    </div>
                    
                    <div class="flex items-center space-x-2">
                        <span>Período: {{ $this->getViewData()['timeRanges'][$this->getViewData()['currentTimeRange']] }}</span>
                        @if($this->getViewData()['currentCategory'] !== 'all')
                            <span>•</span>
                            <span>{{ $this->getViewData()['categories'][$this->getViewData()['currentCategory']] }}</span>
                        @endif
                    </div>
                </div>

                <!-- Toggle para mostrar productos sin ventas (si está permitido) -->
                @if($this->getViewData()['userConfig']['show_empty'])
                    <div class="mt-3 flex items-center">
                        <label class="flex items-center">
                            <input 
                                type="checkbox" 
                                wire:change="toggleShowEmpty"
                                {{ $this->getViewData()['showEmpty'] ? 'checked' : '' }}
                                class="rounded border-gray-300 text-indigo-600 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50"
                            >
                            <span class="ml-2 text-sm text-gray-600 dark:text-gray-400">
                                Incluir productos sin ventas
                            </span>
                        </label>
                    </div>
                @endif
            </div>
        </div>
    </x-filament::card>

    <!-- Estilos adicionales -->
    <style>
        /* Animación para las transiciones de productos */
        .transition-colors {
            transition: background-color 0.15s ease-in-out;
        }
        
        /* Hover effects para productos */
        .hover\:bg-gray-50:hover {
            background-color: rgba(249, 250, 251, 1);
        }
        
        /* Responsive adjustments */
        @media (max-width: 640px) {
            .flex-wrap {
                flex-wrap: wrap;
            }
            
            .gap-2 > * + * {
                margin-left: 0.5rem;
                margin-top: 0.5rem;
            }
        }
        
        /* Custom scrollbar si hay overflow */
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
    </style>
</x-filament::widget>