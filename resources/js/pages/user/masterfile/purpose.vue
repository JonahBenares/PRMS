<script setup>
import { ref, reactive, computed, onMounted, watch } from "vue";
import axios from "axios";
import { Bars3Icon, PlusIcon, ExclamationTriangleIcon, XMarkIcon, PencilSquareIcon } from '@heroicons/vue/24/solid';
import searchbox from '@/composables/searchbox.vue';
import pagination from "@/composables/pagination.vue";
import navigation from "@/components/layouts/navigation.vue";
import modal from "@/components/modal.vue";

// -------------------
// Table state
// -------------------
const purposes = ref([])
const search = ref('')
const page = ref(1)
const perPage = ref(10)
const total = ref(0)
const lastPage = ref(0)
const loading = ref(false)

// -------------------
// Modal state
// -------------------
const isSaving = ref(false)
const showModal = ref(false)
const showDeleteModal = ref(false)
const isEdit = ref(false)
const modalPurpose = reactive({ id: null, purpose_name: "" })
const errors = reactive({ purpose_name: "" })

// -------------------
// Fetch data
// -------------------
const fetchData = async () => {
    loading.value = true
    try {
        const response = await axios.get('/api/purposes', {
            params: {
                page: page.value,
                per_page: perPage.value,
                search: search.value.trim()
            }
        })

        // Assign directly if API returns array
        purposes.value = response.data.data
        total.value = response.data.length
        lastPage.value = 1
    } catch (err) {
        console.error(err)
        purposes.value = []
        total.value = 0
        lastPage.value = 0
    } finally {
        loading.value = false
    }
}

// -------------------
// Watchers for search & pagination
// -------------------
watch(search, () => { page.value = 1; fetchData() })
watch(page, () => fetchData())
watch(perPage, () => { page.value = 1; fetchData() })

// -------------------
// HELPERS
// -------------------
const normalize = (str) => (str || '').trim().toLowerCase()

const purposeNameExists = (name, excludeId = null) =>
    purposes.value.some(purpose =>
        purpose.id !== excludeId && normalize(purpose.purpose_name) === normalize(name)
    )

// -------------------
// REAL-TIME VALIDATION
// -------------------
watch(() => modalPurpose.purpose_name, (val) => {
    const name = (val || '').trim()
    errors.purpose_name = !name
        ? ''
        : (purposeNameExists(name, modalPurpose.id) ? 'This purpose name already exists.' : '')
})

// -------------------
// CAN-SAVE (drives the Save button's disabled state in real time)
// -------------------
const canSave = computed(() => {
    if (isSaving.value) return false

    const name = (modalPurpose.purpose_name || '').trim()

    return !!name && !errors.purpose_name
})

// -------------------
// MODAL ACTIONS
// -------------------
const openAddModal = () => {
    isEdit.value = false
    Object.assign(modalPurpose, { id: null, purpose_name: "" })
    errors.purpose_name = ""
    showModal.value = true
}

const openEditModal = (purpose) => {
    isEdit.value = true
    Object.assign(modalPurpose, { id: purpose.id, purpose_name: purpose.purpose_name })
    errors.purpose_name = ""
    showModal.value = true
}

const closeModal = () => showModal.value = false

// -------------------
// SAVE
// -------------------
const savePurpose = async () => {
    if (isSaving.value) return

    errors.purpose_name = ""

    const purpose_name = (modalPurpose.purpose_name || '').trim()

    if (!purpose_name) {
        errors.purpose_name = "Purpose name is required."
        return
    }

    if (purposeNameExists(purpose_name, modalPurpose.id)) {
        errors.purpose_name = "This purpose name already exists."
        return
    }

    const payload = { purpose_name }

    try {
        isSaving.value = true

        if (isEdit.value) {
            await axios.put(`/api/purposes/${modalPurpose.id}`, payload)
        } else {
            await axios.post('/api/purposes', payload)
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

// -------------------
// DELETE
// -------------------
const openDeleteModal = (purpose) => {
    modalPurpose.id = purpose.id
    modalPurpose.purpose_name = purpose.purpose_name
    showDeleteModal.value = true
}

const closeDeleteModal = () => showDeleteModal.value = false

const deletePurpose = async () => {
    try {
        await axios.delete(`/api/purposes/${modalPurpose.id}`)
        await fetchData()
        showDeleteModal.value = false
    } catch (err) {
        console.error(err)
    }
}

// -------------------
// Initialize
// -------------------
onMounted(fetchData)
</script>

<template>
    <navigation>
        <section class="items-center justify-center py-8 fade-up">
            <div class="bg-white border border-white/20 rounded-2xl shadow-xl max-w-6xl mx-auto">
                <!-- Header -->
                <div class="px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="flex flex-col gap-1">
                        <h2 class="text-2xl font-bold text-gray-600">Purpose</h2>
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
                            Add Purpose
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
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm text-left">
                        <thead class="bg-gray-100 sticky top-0 z-10">
                            <tr class="text-gray-600 uppercase text-xs tracking-wide">
                                <th class="px-6 py-3">Purpose Name</th>
                                <th class="px-6 py-3 w-1">
                                    <div class="flex justify-center">
                                        <Bars3Icon class="size-4" />
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="purpose in purposes" :key="purpose.id" class="transition">
                                <td class="px-6 py-2 font-medium text-gray-800">
                                    {{ purpose.purpose_name }}
                                </td>
                                <td class="px-6 py-2 text-right">
                                    <button
                                        @click="openEditModal(purpose)"
                                        class="inline-flex items-center justify-center p-2 rounded-md text-blue-600 hover:bg-blue-50"
                                        title="Edit"
                                    >
                                        <PencilSquareIcon class="w-4 h-4" />
                                    </button>
                                </td>
                            </tr>

                            <!-- Empty state -->
                            <tr v-if="!loading && purposes?.length === 0">
                                <td colspan="2" class="py-10 text-center text-gray-500">
                                    No purpose found.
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

        <!-- Add/Edit Modal -->
        <modal v-model="showModal">
            <!-- Title -->
            <template #title>
                {{ isEdit ? 'Edit Purpose' : 'Add Purpose' }}
            </template>

            <!-- Close icon -->
            <template #close-icon>
                <XMarkIcon class="w-5 h-5" />
            </template>

            <!-- Body -->
            <div class="flex flex-col gap-4">
                <div>
                    <label class="text-sm font-medium">Purpose Name <span class="text-red-500">*</span></label>
                    <input
                        v-model="modalPurpose.purpose_name"
                        :class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm', errors.purpose_name ? 'input-error' : '']"
                        placeholder="Enter purpose name"
                    />
                    <span v-if="errors.purpose_name" class="text-red-500 text-xs">
                        {{ errors.purpose_name }}
                    </span>
                </div>
            </div>

            <!-- Footer -->
            <template #footer>
                <button
                    @click="showModal = false"
                    class="px-4 py-2 text-sm bg-gray-100 rounded-lg"
                    :disabled="isSaving"
                >
                    Cancel
                </button>

                <button
                    @click="savePurpose"
                    class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg disabled:opacity-50 disabled:cursor-not-allowed"
                    :disabled="isSaving || !canSave"
                >
                    {{ isSaving ? 'Saving...' : 'Save' }}
                </button>
            </template>
        </modal>

        <!-- Delete Modal -->
        <div v-if="showDeleteModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
            <div class="bg-white rounded-2xl shadow-lg w-[600px] max-w-[90%] p-6 text-center absolute top-32">
                <ExclamationTriangleIcon class="w-32 h-32 text-red-600 mx-auto mb-4" />
                <h3 class="!text-2xl font-bold text-gray-800 mb-4">Confirm Deletion</h3>
                <p class="text-gray-600 mb-6">
                    Are you sure you want to delete <span class="font-semibold">{{ modalPurpose.purpose_name }}</span>?
                </p>
                <div class="flex justify-center gap-3">
                    <button @click="closeDeleteModal" class="px-4 py-2 bg-gray-200 rounded hover:bg-gray-300">Cancel</button>
                    <button @click="deletePurpose" class="px-4 py-2 bg-red-600 text-white rounded hover:bg-red-700">Delete</button>
                </div>
            </div>
        </div>
    </navigation>
</template>