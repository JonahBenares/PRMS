<script setup>
import { ref, reactive, computed, watch, onMounted, onUnmounted } from "vue";
import axios from "axios";
import { Bars3Icon, PlusIcon, XMarkIcon, PencilSquareIcon, ChevronDownIcon } from '@heroicons/vue/24/solid';
import searchbox from '@/composables/searchbox.vue';
import pagination from "@/composables/pagination.vue";
import navigation from "@/components/layouts/navigation.vue";
import modal from "@/components/modal.vue";
import searchselect from "@/composables/searchselect.vue";
import { useRole } from "@/composables/useRole";

// admin: everything. power user and user: view only.
const { isAdmin } = useRole()

// Table state
const departments = ref([])
const search = ref('')
const page = ref(1)
const perPage = ref(10)
const total = ref(0)
const lastPage = ref(0)
const loading = ref(false)

// Sorting
const columns = [
    { key: 'company_name', label: 'Company' },
    { key: 'location', label: 'Location' },
    { key: 'department_name', label: 'Department' },
    { key: 'department_code', label: 'Code' },
]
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
const isEdit = ref(false)
const companies = ref([])

const emptyForm = () => ({ id: null, company_id: '', company_location_id: '', department_name: "", department_code: "" })
const emptyErrors = () => ({ company_id: "", company_location_id: "", department_name: "", department_code: "" })

const modalDepartment = reactive(emptyForm())
const errors = reactive(emptyErrors())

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
        const { data } = await axios.get('/api/departments', {
            params: {
                page: page.value,
                per_page: perPage.value,
                search: search.value.trim(),
                sort_by: sortBy.value,
                sort_dir: sortDir.value
            },
            signal: current.signal
        })

        departments.value = data.data
        total.value = data.total
        lastPage.value = data.last_page

        if (page.value > data.last_page) page.value = data.last_page
    } catch (err) {
        if (axios.isCancel(err)) return
        console.error(err)
        departments.value = []
        total.value = 0
        lastPage.value = 0
    } finally {
        if (controller === current) loading.value = false
    }
}

const fetchCompanies = async () => {
    try {
        const { data } = await axios.get('/api/department_companies')
        companies.value = data
    } catch (err) {
        console.error(err)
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

// only admins need the modal options (also handles a role that loads late)
watch(isAdmin, (allowed) => {
    if (allowed && !companies.value.length) fetchCompanies()
}, { immediate: true })

onMounted(fetchData)
onUnmounted(() => {
    clearTimeout(searchTimer)
    controller?.abort()
})

// -------------------
// VALIDATION
// -------------------
const locations = computed(() =>
    companies.value.find(c => c.id === modalDepartment.company_id)?.companylocation ?? []
)

// clear the location only if it doesn't belong to the picked company (keeps it when editing)
watch(() => modalDepartment.company_id, () => {
    errors.company_id = ''
    if (companies.value.length && !locations.value.some(l => l.id === modalDepartment.company_location_id)) {
        modalDepartment.company_location_id = ''
    }
})

const normalize = (str) => (str || '').trim().toLowerCase()

// name: checked within the company + location
const departmentNameExists = (name, excludeId = null) =>
    departments.value.some(department =>
        department.id !== excludeId &&
        department.company_id === modalDepartment.company_id &&
        department.company_location_id === modalDepartment.company_location_id &&
        normalize(department.department_name) === normalize(name)
    )

// code: checked across all locations of the company
const departmentCodeExists = (code, excludeId = null) =>
    departments.value.some(department =>
        department.id !== excludeId &&
        department.company_id === modalDepartment.company_id &&
        normalize(department.department_code) === normalize(code)
    )

const nameError = () => {
    const { id, department_name } = modalDepartment
    return normalize(department_name) && departmentNameExists(department_name, id)
        ? 'This department name already exists in this location.'
        : ''
}

const codeError = () => {
    const { id, department_code } = modalDepartment
    return normalize(department_code) && departmentCodeExists(department_code, id)
        ? 'This department code already exists in this company.'
        : ''
}

watch(
    () => [modalDepartment.company_id, modalDepartment.company_location_id, modalDepartment.department_name],
    () => { errors.department_name = nameError() }
)

watch(
    () => [modalDepartment.company_id, modalDepartment.company_location_id, modalDepartment.department_code],
    () => { errors.department_code = codeError() }
)

watch(() => modalDepartment.company_location_id, () => { errors.company_location_id = '' })

const canSave = computed(() => {
    if (!isAdmin.value || isSaving.value) return false

    const { company_id, company_location_id, department_name, department_code } = modalDepartment

    return !!company_id && !!company_location_id &&
        !!normalize(department_name) && !!normalize(department_code) &&
        !errors.department_name && !errors.department_code
})

// close the modal if the role changes while it is open
watch(isAdmin, (allowed) => {
    if (!allowed) showModal.value = false
})

// -------------------
// MODAL ACTIONS
// -------------------
const openAddModal = () => {
    if (!isAdmin.value) return
    isEdit.value = false
    Object.assign(modalDepartment, emptyForm())
    Object.assign(errors, emptyErrors())
    showModal.value = true
}

const openEditModal = (department) => {
    if (!isAdmin.value) return
    isEdit.value = true
    Object.assign(modalDepartment, {
        id: department.id,
        company_id: department.company_id,
        company_location_id: department.company_location_id,
        department_name: department.department_name,
        department_code: department.department_code,
    })
    Object.assign(errors, emptyErrors())
    showModal.value = true
}

// -------------------
// SAVE
// -------------------
const saveDepartment = async () => {
    if (!canSave.value) return

    const payload = {
        company_id: modalDepartment.company_id,
        company_location_id: modalDepartment.company_location_id,
        department_name: modalDepartment.department_name.trim(),
        department_code: modalDepartment.department_code.trim(),
    }

    try {
        isSaving.value = true

        if (isEdit.value) {
            await axios.put(`/api/departments/${modalDepartment.id}`, payload)
        } else {
            await axios.post('/api/departments', payload)
        }

        await fetchData()
        showModal.value = false
    } catch (err) {
        if (err.response?.status === 422) {
            const backendErrors = err.response.data.errors || {}

            Object.keys(backendErrors).forEach(key => {
                if (key in errors) errors[key] = backendErrors[key][0] // first message only
            })
        } else {
            console.error(err)
            alert(err.response?.data?.message || 'Failed to save department')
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
                    <h2 class="text-2xl font-bold text-gray-600">Departments</h2>

                    <div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full sm:w-auto">
                        <div class="flex-1 sm:flex-none w-full sm:w-96">
                            <searchbox v-model="search" />
                        </div>

                        <button v-if="isAdmin" @click="openAddModal"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg shadow hover:bg-blue-700 transition">
                            <PlusIcon class="w-4 h-4" />
                            Add Department
                        </button>
                    </div>
                </div>

                <div class="border-b">
                    <pagination :page="page" :per-page="perPage" :last-page="lastPage" :total="total"
                        @update:page="page = $event" @update:perPage="perPage = $event" />
                </div>

                <!-- Table -->
                <div :class="['overflow-x-auto transition-opacity', loading && departments.length ? 'opacity-60' : '']">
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
                            <tr v-for="department in departments" :key="department.id" class="transition hover:bg-gray-50">
                                <td class="px-6 py-2 text-gray-600">{{ department.company?.company_name ?? '—' }}</td>
                                <td class="px-6 py-2 text-gray-600">{{ department.location?.location ?? '—' }}</td>
                                <td class="px-6 py-2 font-medium text-gray-800">{{ department.department_name }}</td>
                                <td class="px-6 py-2 text-gray-600">{{ department.department_code }}</td>
                                <td v-if="isAdmin" class="px-6 py-2 text-right">
                                    <button @click="openEditModal(department)" title="Edit"
                                        class="inline-flex items-center justify-center p-2 rounded-md text-blue-600 hover:bg-blue-50">
                                        <PencilSquareIcon class="w-4 h-4" />
                                    </button>
                                </td>
                            </tr>

                            <tr v-if="loading && !departments.length">
                                <td :colspan="colCount" class="py-10 text-center text-gray-400">Loading...</td>
                            </tr>
                            <tr v-if="!loading && !departments.length">
                                <td :colspan="colCount" class="py-10 text-center text-gray-500">No departments found.</td>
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

        <Teleport to="body">
            <modal v-model="showModal">
                <template #title>
                    {{ isEdit ? 'Edit Department' : 'Add Department' }}
                </template>

                <template #close-icon>
                    <XMarkIcon class="w-5 h-5" />
                </template>

                <div class="flex flex-col gap-4">
                    <div>
                        <label class="text-sm font-medium">Company <span class="text-red-500">*</span></label>
                        <div class="mt-1">
                            <searchselect v-model="modalDepartment.company_id" :options="companies"
                                label-key="company_name" placeholder="Search or select company"
                                empty-text="No company found." />
                        </div>
                        <span v-if="errors.company_id" class="text-red-500 text-xs">{{ errors.company_id }}</span>
                    </div>

                    <div>
                        <label class="text-sm font-medium">Location <span class="text-red-500">*</span></label>
                        <div class="mt-1">
                            <searchselect v-model="modalDepartment.company_location_id" :options="locations"
                                label-key="location" placeholder="Search or select location"
                                empty-text="No location found." :disabled="!modalDepartment.company_id" />
                        </div>
                        <span v-if="errors.company_location_id" class="text-red-500 text-xs">{{ errors.company_location_id }}</span>
                    </div>

                    <div>
                        <label class="text-sm font-medium">Department Name <span class="text-red-500">*</span></label>
                        <input v-model="modalDepartment.department_name" @keyup.enter="saveDepartment"
                            :class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm', errors.department_name ? 'input-error' : '']"
                            placeholder="Enter department name" />
                        <span v-if="errors.department_name" class="text-red-500 text-xs">{{ errors.department_name }}</span>
                    </div>

                    <div>
                        <label class="text-sm font-medium">Department Code <span class="text-red-500">*</span></label>
                        <input v-model="modalDepartment.department_code" @keyup.enter="saveDepartment"
                            :class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm', errors.department_code ? 'input-error' : '']"
                            placeholder="Enter department code" />
                        <span v-if="errors.department_code" class="text-red-500 text-xs">{{ errors.department_code }}</span>
                    </div>
                </div>

                <template #footer>
                    <button @click="showModal = false" :disabled="isSaving"
                        class="px-4 py-2 text-sm bg-gray-100 rounded-lg">
                        Cancel
                    </button>

                    <button @click="saveDepartment" :disabled="!canSave"
                        class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg disabled:opacity-50 disabled:cursor-not-allowed">
                        {{ isSaving ? 'Saving...' : 'Save' }}
                    </button>
                </template>
            </modal>
        </Teleport>
    </navigation>
</template>