<script setup>
import { ref, reactive, computed, onMounted, onUnmounted, watch } from "vue";
import axios from "axios";
import { Bars3Icon, PlusIcon, ExclamationTriangleIcon, XMarkIcon, PencilSquareIcon, ChevronDownIcon } from '@heroicons/vue/24/solid';
import searchbox from '@/composables/searchbox.vue';
import pagination from "@/composables/pagination.vue";
import navigation from "@/components/layouts/navigation.vue";
import modal from "@/components/modal.vue";
import { useRole } from "@/composables/useRole";

// admin: everything. power user: view + add. user: view only.
const { isAdmin, canAdd } = useRole()
const canAddPurpose = computed(() => canAdd('purpose'))

// Table state
const purposes = ref([])
const search = ref('')
const page = ref(1)
const perPage = ref(10)
const total = ref(0)
const lastPage = ref(0)
const loading = ref(false)

// Sorting
const columns = [{ key: 'purpose_name', label: 'Purpose Name' }]
const sortBy = ref('')
const sortDir = ref('asc')
const colCount = computed(() => columns.length + (isAdmin.value ? 1 : 0))

const toggleSort = (key) => {
    if (sortBy.value === key) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc'
    } else {
        sortBy.value = key
        sortDir.value = 'asc'
    }
}

// Modal state
const isSaving = ref(false)
const showModal = ref(false)
const showDeleteModal = ref(false)
const isEdit = ref(false)
const modalPurpose = reactive({ id: null, purpose_name: "" })
const errors = reactive({ purpose_name: "" })

// -------------------
// FETCH
// -------------------
let controller = null
let searchTimer = null

const fetchData = async () => {
    controller?.abort()
    const current = (controller = new AbortController())
    loading.value = true

    try {
        const { data } = await axios.get('/api/purposes', {
            params: {
                page: page.value,
                per_page: perPage.value,
                search: search.value.trim(),
                sort_by: sortBy.value,
                sort_dir: sortDir.value
            },
            signal: current.signal
        })

        purposes.value = data.data
        total.value = data.total
        lastPage.value = data.last_page

        if (page.value > data.last_page) page.value = data.last_page
    } catch (err) {
        if (axios.isCancel(err)) return
        console.error(err)
        purposes.value = []
        total.value = 0
        lastPage.value = 0
    } finally {
        if (controller === current) loading.value = false
    }
}

// go back to page 1; the page watcher fetches if the page changed
const reload = () => {
    if (page.value !== 1) page.value = 1
    else fetchData()
}

watch(search, () => {
    clearTimeout(searchTimer)
    searchTimer = setTimeout(reload, 350)
})
watch([perPage, sortBy, sortDir], reload)
watch(page, fetchData)

onMounted(fetchData)
onUnmounted(() => {
    clearTimeout(searchTimer)
    controller?.abort()
})

// -------------------
// VALIDATION
// -------------------
const normalize = (str) => (str || '').trim().toLowerCase()

const purposeNameExists = (name, excludeId = null) =>
    purposes.value.some(purpose =>
        purpose.id !== excludeId && normalize(purpose.purpose_name) === normalize(name)
    )

watch(() => modalPurpose.purpose_name, (val) => {
    const name = (val || '').trim()
    errors.purpose_name = name && purposeNameExists(name, modalPurpose.id)
        ? 'This purpose name already exists.'
        : ''
})

const hasPermission = computed(() => (isEdit.value ? isAdmin.value : canAddPurpose.value))

const canSave = computed(() =>
    hasPermission.value &&
    !isSaving.value &&
    !!normalize(modalPurpose.purpose_name) &&
    !errors.purpose_name
)

// close the modals if the role changes while they are open
watch(hasPermission, (allowed) => {
    if (!allowed) showModal.value = false
})
watch(isAdmin, (allowed) => {
    if (!allowed) showDeleteModal.value = false
})

// -------------------
// MODAL ACTIONS
// -------------------
const openAddModal = () => {
    if (!canAddPurpose.value) return
    isEdit.value = false
    Object.assign(modalPurpose, { id: null, purpose_name: "" })
    errors.purpose_name = ""
    showModal.value = true
}

const openEditModal = (purpose) => {
    if (!isAdmin.value) return
    isEdit.value = true
    Object.assign(modalPurpose, { id: purpose.id, purpose_name: purpose.purpose_name })
    errors.purpose_name = ""
    showModal.value = true
}

// -------------------
// SAVE
// -------------------
const savePurpose = async () => {
    if (!canSave.value) return

    const payload = { purpose_name: modalPurpose.purpose_name.trim() }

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
            errors.purpose_name = err.response.data.errors?.purpose_name?.[0] || 'Invalid purpose name.'
        } else {
            console.error(err)
            alert(err.response?.data?.message || 'Failed to save purpose')
        }
    } finally {
        isSaving.value = false
    }
}

// -------------------
// DELETE (admin)
// -------------------
const openDeleteModal = (purpose) => {
    if (!isAdmin.value) return
    Object.assign(modalPurpose, { id: purpose.id, purpose_name: purpose.purpose_name })
    showDeleteModal.value = true
}

const deletePurpose = async () => {
    if (!isAdmin.value) return

    try {
        await axios.delete(`/api/purposes/${modalPurpose.id}`)
        await fetchData()
        showDeleteModal.value = false
    } catch (err) {
        console.error(err)
        alert(err.response?.data?.message || 'Failed to delete purpose')
    }
}
</script>

<template>
    <navigation>
        <section class="items-center justify-center py-8 fade-up">
            <div class="bg-white border border-white/20 rounded-2xl shadow-xl max-w-6xl mx-auto">
                <!-- Header -->
                <div class="px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <h2 class="text-2xl font-bold text-gray-600">Purpose</h2>

                    <div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full sm:w-auto">
                        <div class="flex-1 sm:flex-none w-full sm:w-96">
                            <searchbox v-model="search" />
                        </div>

                        <button v-if="canAddPurpose" @click="openAddModal"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg shadow hover:bg-blue-700 transition">
                            <PlusIcon class="w-4 h-4" />
                            Add Purpose
                        </button>
                    </div>
                </div>

                <div class="border-b">
                    <pagination :page="page" :per-page="perPage" :last-page="lastPage" :total="total"
                        @update:page="page = $event" @update:perPage="perPage = $event" />
                </div>

                <!-- Table -->
                <div :class="['overflow-x-auto transition-opacity', loading && purposes.length ? 'opacity-60' : '']">
                    <table class="min-w-full text-sm text-left">
                        <thead class="bg-gray-100 sticky top-0 z-10">
                            <tr class="text-gray-600 uppercase text-xs tracking-wide">
                                <th v-for="col in columns" :key="col.key" class="px-6 py-3"
                                    :aria-sort="sortBy === col.key ? (sortDir === 'asc' ? 'ascending' : 'descending') : 'none'">
                                    <button type="button" @click="toggleSort(col.key)"
                                        class="inline-flex items-center gap-1 uppercase font-bold hover:text-blue-600">
                                        {{ col.label }}
                                        <ChevronDownIcon :class="['w-3 h-3 transition',
                                            sortBy === col.key ? 'text-blue-600' : 'opacity-30',
                                            sortBy === col.key && sortDir === 'asc' ? 'rotate-180' : '']" />
                                    </button>
                                </th>
                                <th v-if="isAdmin" class="px-6 py-3 w-1">
                                    <div class="flex justify-center">
                                        <Bars3Icon class="size-4" />
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="purpose in purposes" :key="purpose.id" class="transition hover:bg-gray-50">
                                <td class="px-6 py-2 font-medium text-gray-800">{{ purpose.purpose_name }}</td>
                                <td v-if="isAdmin" class="px-6 py-2 text-right">
                                    <button @click="openEditModal(purpose)" title="Edit"
                                        class="inline-flex items-center justify-center p-2 rounded-md text-blue-600 hover:bg-blue-50">
                                        <PencilSquareIcon class="w-4 h-4" />
                                    </button>
                                </td>
                            </tr>

                            <tr v-if="loading && !purposes.length">
                                <td :colspan="colCount" class="py-10 text-center text-gray-400">Loading...</td>
                            </tr>
                            <tr v-if="!loading && !purposes.length">
                                <td :colspan="colCount" class="py-10 text-center text-gray-500">No purpose found.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="border-t">
                    <pagination :page="page" :per-page="perPage" :last-page="lastPage" :total="total"
                        @update:page="page = $event" @update:perPage="perPage = $event" />
                </div>
            </div>
        </section>

        <!-- Add/Edit Modal -->
        <modal v-model="showModal">
            <template #title>
                {{ isEdit ? 'Edit Purpose' : 'Add Purpose' }}
            </template>

            <template #close-icon>
                <XMarkIcon class="w-5 h-5" />
            </template>

            <div>
                <label class="text-sm font-medium">Purpose Name <span class="text-red-500">*</span></label>
                <input v-model="modalPurpose.purpose_name" @keyup.enter="savePurpose"
                    :class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm', errors.purpose_name ? 'input-error' : '']"
                    placeholder="Enter purpose name" />
                <span v-if="errors.purpose_name" class="text-red-500 text-xs">{{ errors.purpose_name }}</span>
            </div>

            <template #footer>
                <button @click="showModal = false" :disabled="isSaving"
                    class="px-4 py-2 text-sm bg-gray-100 rounded-lg">
                    Cancel
                </button>

                <button @click="savePurpose" :disabled="!canSave"
                    class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg disabled:opacity-50 disabled:cursor-not-allowed">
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
                    <button @click="showDeleteModal = false" class="px-4 py-2 bg-gray-200 rounded hover:bg-gray-300">Cancel</button>
                    <button @click="deletePurpose" class="px-4 py-2 bg-red-600 text-white rounded hover:bg-red-700">Delete</button>
                </div>
            </div>
        </div>
    </navigation>
</template>