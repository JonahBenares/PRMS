<script setup>
// Searchable dropdown, same look and behaviour as the department dropdown in Employees.vue.
// Put it in @/composables/searchselect.vue
//
// Single:    <searchselect v-model="companyId" :options="companies" label-key="company_name" />
// Multiple:  <searchselect v-model="ids" :options="employees" label-key="employee_name" multiple />
import { ref, computed, watch, onMounted, onBeforeUnmount } from "vue";
import { ChevronUpDownIcon, CheckIcon } from '@heroicons/vue/24/solid';

const props = defineProps({
    modelValue: { type: [Number, String, Array, null], default: null },
    options: { type: Array, default: () => [] },
    labelKey: { type: String, default: 'label' },
    valueKey: { type: String, default: 'id' },
    placeholder: { type: String, default: 'Search or select' },
    emptyText: { type: String, default: 'No results found.' },
    multiple: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    error: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue']);

const box = ref(null);
const show = ref(false);
const highlight = ref(0);
const text = ref('');

const normalize = (str) => String(str ?? '').trim().toLowerCase();
const labelOf = (opt) => opt[props.labelKey];
const valueOf = (opt) => opt[props.valueKey];

const selectedValues = computed(() =>
    props.multiple && Array.isArray(props.modelValue) ? props.modelValue : []
);

const selectedOption = computed(() =>
    props.multiple ? null : (props.options.find(o => valueOf(o) === props.modelValue) ?? null)
);

// Single mode: keep the input text in sync with the chosen option
watch(selectedOption, (opt) => {
    if (!props.multiple) text.value = opt ? labelOf(opt) : '';
}, { immediate: true });

const filtered = computed(() => {
    const q = normalize(text.value);
    // When something is already selected, show the full list on open
    if (!q || (!props.multiple && selectedOption.value && q === normalize(labelOf(selectedOption.value)))) {
        return props.options;
    }
    return props.options.filter(o => normalize(labelOf(o)).includes(q));
});

const isSelected = (opt) =>
    props.multiple ? selectedValues.value.includes(valueOf(opt)) : props.modelValue === valueOf(opt);

const inputPlaceholder = computed(() =>
    props.multiple && selectedValues.value.length
        ? `${selectedValues.value.length} selected`
        : props.placeholder
);

const allFilteredSelected = computed(() =>
    filtered.value.length > 0 && filtered.value.every(o => isSelected(o))
);

const openList = () => {
    if (props.disabled) return;
    show.value = true;
    highlight.value = 0;
};

const closeList = () => {
    show.value = false;
    // drop whatever was typed but not picked
    text.value = props.multiple ? '' : (selectedOption.value ? labelOf(selectedOption.value) : '');
};

const onInput = (e) => {
    text.value = e.target.value;
    highlight.value = 0;
    show.value = true;
};

const select = (opt) => {
    const value = valueOf(opt);

    if (props.multiple) {
        emit('update:modelValue',
            selectedValues.value.includes(value)
                ? selectedValues.value.filter(v => v !== value)
                : [...selectedValues.value, value]
        );
        return; // stays open so several can be picked at the same time
    }

    emit('update:modelValue', value);
    text.value = labelOf(opt);
    show.value = false;
};

// Select / clear everything that matches the current search
const toggleAll = () => {
    const ids = filtered.value.map(valueOf);

    emit('update:modelValue',
        allFilteredSelected.value
            ? selectedValues.value.filter(v => !ids.includes(v))
            : [...new Set([...selectedValues.value, ...ids])]
    );
};

const onKeydown = (e) => {
    if (!show.value && ['ArrowDown', 'ArrowUp'].includes(e.key)) {
        openList();
        return;
    }
    const max = filtered.value.length - 1;
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        highlight.value = Math.min(highlight.value + 1, max);
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        highlight.value = Math.max(highlight.value - 1, 0);
    } else if (e.key === 'Enter') {
        e.preventDefault();
        const opt = filtered.value[highlight.value];
        if (opt) select(opt);
    } else if (e.key === 'Escape') {
        closeList();
    }
};

// Close the dropdown when clicking outside of it
const onClickOutside = (e) => {
    if (show.value && box.value && !box.value.contains(e.target)) closeList();
};

onMounted(() => document.addEventListener('mousedown', onClickOutside));
onBeforeUnmount(() => document.removeEventListener('mousedown', onClickOutside));
</script>

<template>
    <div ref="box" class="relative">
        <div class="relative">
            <input
                :value="text"
                @input="onInput"
                @focus="openList"
                @click="openList"
                @keydown="onKeydown"
                type="text"
                autocomplete="off"
                :disabled="disabled"
                :placeholder="inputPlaceholder"
                :class="[
                    'w-full border rounded-lg pl-3 pr-9 py-2 text-sm disabled:bg-gray-100 disabled:cursor-not-allowed',
                    error ? 'input-error' : ''
                ]"
            />
            <ChevronUpDownIcon
                class="w-4 h-4 text-gray-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"
            />
        </div>

        <div v-if="show" class="absolute z-20 mt-1 w-full bg-white border rounded-lg shadow-lg text-sm">
            <div
                v-if="multiple && filtered.length"
                class="px-3 py-1.5 flex items-center justify-between text-xs border-b"
            >
                <button type="button" @mousedown.prevent="toggleAll" class="text-blue-600 hover:underline">
                    {{ allFilteredSelected ? 'Clear' : 'Select all' }} ({{ filtered.length }})
                </button>
                <span class="text-gray-500">{{ selectedValues.length }} selected</span>
            </div>

            <ul class="max-h-40 overflow-y-auto">
                <li
                    v-for="(opt, index) in filtered"
                    :key="valueOf(opt)"
                    @mousedown.prevent="select(opt)"
                    @mouseenter="highlight = index"
                    :class="[
                        'px-3 py-1.5 cursor-pointer flex items-center justify-between gap-2',
                        index === highlight ? 'bg-blue-50 text-blue-700' : 'text-gray-700',
                        !multiple && isSelected(opt) ? 'font-semibold' : ''
                    ]"
                >
                    <span class="flex items-center gap-2 min-w-0">
                        <input
                            v-if="multiple"
                            type="checkbox"
                            :checked="isSelected(opt)"
                            class="pointer-events-none"
                            tabindex="-1"
                        />
                        <span class="truncate">{{ labelOf(opt) }}</span>
                    </span>
                    <CheckIcon v-if="!multiple && isSelected(opt)" class="w-4 h-4 text-blue-600 shrink-0" />
                </li>

                <li v-if="filtered.length === 0" class="px-3 py-1.5 text-gray-500">
                    {{ emptyText }}
                </li>
            </ul>
        </div>
    </div>
</template>
