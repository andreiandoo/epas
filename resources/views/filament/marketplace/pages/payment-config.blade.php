<x-filament-panels::page>
    @include('filament.marketplace.settings.page-styles')
    <div class="ep-cfg space-y-4">
        @if(!$hasPaymentMethods)
            {{-- No payment methods configured --}}
            <div class="ep-card">
                <div class="ep-row-l" style="align-items:flex-start">
                    <div class="ep-ico"><x-heroicon-o-credit-card /></div>
                    <div>
                        <h3 class="ep-card-title">{{ __('No Payment Methods Available') }}</h3>
                        <p class="ep-card-sub">
                            {{ __('No payment methods have been assigned to your marketplace yet. Please contact the platform administrator to enable payment processing.') }}
                        </p>
                    </div>
                </div>
            </div>
        @else
            {{-- Payment Methods List --}}
            <div class="grid gap-4">
                @foreach($paymentMethods as $pm)
                    <div class="ep-card">
                        <div class="ep-row">
                            <div class="ep-row-l">
                                @if($pm['icon'])
                                    <div class="ep-ico"><img src="{{ $pm['icon'] }}" alt="{{ $pm['name'] }}" /></div>
                                @else
                                    <div class="ep-ico"><x-heroicon-o-credit-card /></div>
                                @endif
                                <div style="min-width:0">
                                    <div class="ep-pills">
                                        <h3 class="ep-card-title">{{ $pm['name'] }}</h3>
                                        @if($pm['is_default'])
                                            <span class="ep-pill ep-pill--info">{{ __('Default') }}</span>
                                        @endif
                                        @if($pm['is_active'])
                                            <span class="ep-pill ep-pill--ok"><span class="ep-dot"></span>{{ __('Active') }}</span>
                                        @else
                                            <span class="ep-pill ep-pill--mute">{{ __('Inactive') }}</span>
                                        @endif
                                        @if(!$pm['is_configured'])
                                            <span class="ep-pill ep-pill--warn">{{ __('Not Configured') }}</span>
                                        @endif
                                    </div>
                                    <p class="ep-card-sub">{{ $pm['description'] }}</p>
                                </div>
                            </div>
                            <div>
                                <button type="button" wire:click="editPaymentMethod({{ $pm['id'] }})" class="ep-btn">
                                    <x-heroicon-o-cog-6-tooth />
                                    {{ __('Configure') }}
                                </button>
                            </div>
                        </div>

                        {{-- Configuration Form (shown when editing this payment method) --}}
                        @if($this->editingPaymentMethodId === $pm['id'])
                            <div class="ep-sect">
                                <form wire:submit.prevent="savePaymentMethod" autocomplete="off">
                                    {{-- Hidden field to prevent autofill --}}
                                    <input type="text" style="display:none" />
                                    <input type="password" style="display:none" />

                                    <div class="space-y-6">
                                        {{-- Status toggles --}}
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <label class="flex items-center gap-3">
                                                <input type="checkbox" wire:model="formData.is_active" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                                                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Enable this payment method') }}</span>
                                            </label>
                                            <label class="flex items-center gap-3">
                                                <input type="checkbox" wire:model="formData.is_default" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                                                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Set as default payment method') }}</span>
                                            </label>
                                        </div>

                                        {{-- Dynamic settings fields based on schema with sections --}}
                                        @if(count($pm['settings_schema']) > 0)
                                            @php
                                                $sections = $pm['settings_sections'] ?? [];
                                                $fieldsBySection = collect($pm['settings_schema'])->groupBy(fn($f) => $f['section'] ?? 'default');
                                            @endphp

                                            @foreach($fieldsBySection as $sectionKey => $fields)
                                                <div class="mt-4">
                                                    @if(isset($sections[$sectionKey]))
                                                        <div class="mb-3">
                                                            <h4 class="ep-sect-h" style="margin-bottom:2px">{{ $sections[$sectionKey]['label'] }}</h4>
                                                            @if(isset($sections[$sectionKey]['description']))
                                                                <p class="ep-help" style="margin-top:0">{{ $sections[$sectionKey]['description'] }}</p>
                                                            @endif
                                                            @if(!empty($sections[$sectionKey]['info_html']))
                                                                {{-- Section-level guidance (e.g. Stripe webhook URL + event list).
                                                                     Pre-substituted in PaymentConfig::placeholdersForProvider,
                                                                     so any {WEBHOOK_URL} is already the live per-marketplace URL. --}}
                                                                <div class="ep-info">
                                                                    {!! $sections[$sectionKey]['info_html'] !!}
                                                                </div>
                                                            @endif
                                                        </div>
                                                    @elseif($sectionKey === 'default')
                                                        <h4 class="ep-sect-h">{{ __('Configuration Settings') }}</h4>
                                                    @endif

                                                    <div class="ep-fields" @if($sectionKey === 'mode') style="padding:0;background:transparent" @endif>
                                                        @foreach($fields as $field)
                                                            <div class="{{ ($field['type'] ?? 'text') === 'textarea' ? 'md:col-span-2' : '' }} {{ ($field['type'] ?? 'text') === 'boolean' ? 'md:col-span-2' : '' }}">
                                                                @if(($field['type'] ?? 'text') !== 'boolean')
                                                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                                                                        {{ $field['label'] }}
                                                                        @if($field['required'] ?? false)
                                                                            <span class="text-danger-500">*</span>
                                                                        @endif
                                                                    </label>
                                                                @endif

                                                                @if(($field['type'] ?? 'text') === 'textarea')
                                                                    <textarea
                                                                        wire:model="formData.settings.{{ $field['key'] }}"
                                                                        rows="3"
                                                                        autocomplete="off"
                                                                        data-lpignore="true"
                                                                        data-form-type="other"
                                                                        class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500 font-mono text-sm"
                                                                        placeholder="{{ $field['placeholder'] ?? '' }}"
                                                                        @if($field['required'] ?? false) required @endif
                                                                    ></textarea>
                                                                @elseif(($field['type'] ?? 'text') === 'password')
                                                                    <input
                                                                        type="password"
                                                                        wire:model="formData.settings.{{ $field['key'] }}"
                                                                        autocomplete="new-password"
                                                                        data-lpignore="true"
                                                                        data-form-type="other"
                                                                        class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500 font-mono text-sm"
                                                                        placeholder="{{ $field['placeholder'] ?? '' }}"
                                                                        @if($field['required'] ?? false) required @endif
                                                                    />
                                                                @elseif(($field['type'] ?? 'text') === 'boolean')
                                                                    <label class="flex items-center gap-2">
                                                                        <input
                                                                            type="checkbox"
                                                                            wire:model="formData.settings.{{ $field['key'] }}"
                                                                            class="rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                                                                        />
                                                                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ $field['label'] }}</span>
                                                                    </label>
                                                                @elseif(($field['type'] ?? 'text') === 'select')
                                                                    <select
                                                                        wire:model="formData.settings.{{ $field['key'] }}"
                                                                        autocomplete="off"
                                                                        class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500"
                                                                        @if($field['required'] ?? false) required @endif
                                                                    >
                                                                        <option value="">{{ __('Select...') }}</option>
                                                                        @foreach($field['options'] ?? [] as $option)
                                                                            <option value="{{ $option }}">{{ __(ucfirst($option)) }}</option>
                                                                        @endforeach
                                                                    </select>
                                                                @elseif(($field['type'] ?? 'text') === 'number')
                                                                    <input
                                                                        type="number"
                                                                        wire:model="formData.settings.{{ $field['key'] }}"
                                                                        autocomplete="off"
                                                                        data-lpignore="true"
                                                                        data-form-type="other"
                                                                        class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500"
                                                                        placeholder="{{ $field['placeholder'] ?? '' }}"
                                                                        @if($field['required'] ?? false) required @endif
                                                                    />
                                                                @else
                                                                    <input
                                                                        type="text"
                                                                        wire:model="formData.settings.{{ $field['key'] }}"
                                                                        autocomplete="off"
                                                                        data-lpignore="true"
                                                                        data-form-type="other"
                                                                        class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500 font-mono text-sm"
                                                                        placeholder="{{ $field['placeholder'] ?? '' }}"
                                                                        @if($field['required'] ?? false) required @endif
                                                                    />
                                                                @endif

                                                                @if(!empty($field['help_html']))
                                                                    {{-- Per-field guidance. Placeholders ({WEBHOOK_URL} etc.)
                                                                         are pre-substituted in PaymentConfig::loadPaymentMethods. --}}
                                                                    <div class="ep-help">
                                                                        {!! $field['help_html'] !!}
                                                                    </div>
                                                                @endif
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            @endforeach
                                        @endif

                                        {{-- Form actions --}}
                                        <div class="flex items-center justify-end gap-3 mt-6">
                                            <button
                                                type="button"
                                                wire:click="cancelEdit"
                                                class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 dark:bg-gray-700 dark:text-gray-300 dark:border-gray-600 dark:hover:bg-gray-600"
                                            >
                                                {{ __('Cancel') }}
                                            </button>
                                            <button
                                                type="submit"
                                                class="px-4 py-2 text-sm font-medium text-white bg-primary-600 rounded-lg hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500"
                                            >
                                                {{ __('Save Configuration') }}
                                            </button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-panels::page>
