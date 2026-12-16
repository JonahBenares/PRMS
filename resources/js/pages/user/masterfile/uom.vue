<script setup>
import { ref, reactive, computed, watch, onMounted } from "vue";
import axios from "axios";
import { Bars3Icon, PlusIcon, PencilSquareIcon, XMarkIcon } from '@heroicons/vue/24/solid';

import { useTable } from '@/composables/useTable'
import searchbox from '@/composables/searchbox.vue';
import pagination from "@/composables/pagination.vue";
import navigation from "@/components/layouts/navigation.vue";
import modal from "@/components/modal.vue";

const {
    items: uoms,
    search,
    page,
    perPage,
    total,
    lastPage,
    loading,
    fetchData
} = useTable('/api/uoms')

onMounted(fetchData)

const isSaving = ref(false)

// Modal states
const showModal = ref(false)
const isEdit = ref(false)
const modalUom = reactive({ id: null, uom_name: "" })
const errors = reactive({ uom_name: "" })

// -------------------
// HELPERS
// -------------------
const normalize = (str) => (str || '').trim().toLowerCase()

const uomNameExists = (name, excludeId = null) =>
    uoms.value.some(uom =>
        uom.id !== excludeId && normalize(uom.uom_name) === normalize(name)
    )

// -------------------
// REAL-TIME VALIDATION
// -------------------
watch(() => modalUom.uom_name, (val) => {
    const name = (val || '').trim()
    errors.uom_name = !name
        ? ''
        : (uomNameExists(name, modalUom.id) ? 'This UOM name already exists.' : '')
})

// -------------------
// CAN-SAVE (drives the Save button's disabled state in real time)
// -------------------
const canSave = computed(() => {
    if (isSaving.value) return false

    const name = (modalUom.uom_name || '').trim()

    return !!name && !errors.uom_name
})

// -------------------
// MODAL ACTIONS
// -------------------
const openAddModal = () => {
    isEdit.value = false
    Object.assign(modalUom, { id: null, uom_name: "" })
    Object.assign(errors, { uom_name: "" })
    showModal.value = true
}

const openEditModal = (uom) => {
    isEdit.value = true
    Object.assign(modalUom, { id: uom.id, uom_name: uom.uom_name })
    Object.assign(errors, { uom_name: "" })
    showModal.value = true
}

// -------------------
// SAVE
// -------------------
const saveUom = async () => {
    if (isSaving.value) return

    Object.assign(errors, { uom_name: "" })

    const uom_name = (modalUom.uom_name || '').trim()

    if (!uom_name) {
        errors.uom_name = "UOM name is required."
        return
    }

    if (uomNameExists(uom_name, modalUom.id)) {
        errors.uom_name = "This UOM name already exists."
        return
    }

    const payload = { uom_name }

    try {
        isSaving.value = true

        if (isEdit.value) {
            await axios.put(`/api/uoms/${modalUom.id}`, payload)
        } else {
            await axios.post('/api/uoms', payload)
        }

        await fetchData()
        showModal.value = false
    } catch (err) {
        if (err.response?.status === 422) {
            const backendErrors = err.response.data.errors || {}

            Object.keys(backendErrors).forEach(key => {
                if (key in errors) errors[key] = backendErrors[key][0] // first message only
            })

            // Server says duplicate but local list was stale -> refresh
            if (!Object.keys(backendErrors).length) await fetchData()
        } else {
            console.error(err)
        }
    } finally {
        isSaving.value = false
    }
}
</script>

<template>
    <navigation>
        <section class="items-center justify-center py-8 fade-up">
            <div class="bg-white border border-white/20 rounded-2xl shadow-xl max-w-6xl mx-auto">
                <!-- Header -->
                <div class="px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="flex flex-col gap-1">
                        <h2 class="text-2xl font-bold text-gray-600">UOM</h2>
                    </div>

                    <div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full sm:w-auto">
                        <div class="flex-1 sm:flex-none w-full sm:w-96">
                            <searchbox v-model="search" />
                        </div>

                        <button
                            @click="openAddModal"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2
                                   px-4 py-2 bg-blue-600 text-white text-sm font-medium
                                   rounded-lg shadow hover:bg-blue-700 transition"
                        >
                            <PlusIcon class="w-4 h-4" />
                            Add UOM
                        </button>
                    </div>
                </div>

                <div class="border-b">
                    <pagination
                        :page="page"
                        :per-page="perPage"
                        :last-page="lastPage"
                        :total="total"
                        @update:page="page = $event"
                        @update:perPage="perPage = $event"
                    />
                </div>

                <!-- Table -->
                <div class="overflow-hidden">
                    <table class="min-w-full text-sm text-left">
                        <thead class="bg-gray-100 sticky top-0 z-10">
                            <tr class="text-gray-600 uppercase text-xs tracking-wide">
                                <th class="px-6 py-3">UOM Name</th>
                                <th class="px-6 py-3 w-1">
                                    <div class="flex justify-center">
                                        <Bars3Icon class="size-4" />
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="uom in uoms" :key="uom.id" class="hover:bg-gray-50 transition">
                                <td class="px-6 py-2 font-medium text-gray-800">
                                    {{ uom.uom_name }}
                                </td>
                                <td class="px-6 py-2 text-right">
                                    <button
                                        @click="openEditModal(uom)"
                                        class="inline-flex items-center justify-center p-2 rounded-md text-blue-600 hover:bg-blue-50"
                                        title="Edit"
                                    >
                                        <PencilSquareIcon class="w-4 h-4" />
                                    </button>
                                </td>
                            </tr>

                            <tr v-if="!loading && uoms.length === 0">
                                <td colspan="2" class="py-10 text-center text-gray-500">
                                    No UOM found.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="border-t">
                    <pagination
                        :page="page"
                        :per-page="perPage"
                        :last-page="lastPage"
                        :total="total"
                        @update:page="page = $event"
                        @update:perPage="perPage = $event"
                    />
                </div>
            </div>
        </section>

        <!-- Modal -->
        <modal v-model="showModal">
            <template #title>
                {{ isEdit ? 'Edit UOM' : 'Add UOM' }}
            </template>

            <template #close-icon>
                <XMarkIcon class="w-5 h-5" />
            </template>

            <div class="flex flex-col gap-4">
                <div>
                    <label class="text-sm font-medium">UOM Name <span class="text-red-500">*</span></label>
                    <input
                        v-model="modalUom.uom_name"
                        :class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm', errors.uom_name ? 'input-error' : '']"
                        placeholder="Enter UOM name"
                    />
                    <span v-if="errors.uom_name" class="text-red-500 text-xs">
                        {{ errors.uom_name }}
                    </span>
                </div>
            </div>

            <template #footer>
                <button
                    @click="showModal = false"
                    class="px-4 py-2 text-sm bg-gray-100 rounded-lg"
                    :disabled="isSaving"
                >
                    Cancel
                </button>

                <button
                    @click="saveUom"
                    class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg disabled:opacity-50 disabled:cursor-not-allowed"
                    :disabled="isSaving || !canSave"
                >
                    {{ isSaving ? 'Saving...' : 'Save' }}
                </button>
            </template>
        </modal>
    </navigation>
</template>