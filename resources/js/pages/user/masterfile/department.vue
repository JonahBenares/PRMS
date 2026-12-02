<script setup>
import { ref, reactive, computed, watch, onMounted } from "vue";
import axios from "axios";
import { Bars3Icon, PlusIcon, XMarkIcon, PencilSquareIcon } from '@heroicons/vue/24/solid';
import { useTable } from '@/composables/useTable'
import searchbox from '@/composables/searchbox.vue';
import pagination from "@/composables/pagination.vue";
import navigation from "@/components/layouts/navigation.vue";
import modal from "@/components/modal.vue";

const {
    items: departments,
    search,
    page,
    perPage,
    total,
    lastPage,
    loading,
    fetchData
} = useTable('/api/departments')

onMounted(fetchData)

const isSaving = ref(false)

// Modal states
const showModal = ref(false);
const isEdit = ref(false);
const modalDepartment = reactive({ id: null, department_name: "", department_code: "" });
const errors = reactive({ department_name: "", department_code: "" });

// -------------------
// HELPERS
// -------------------
const normalize = (str) => (str || '').trim().toLowerCase()

const departmentNameExists = (name, excludeId = null) =>
    departments.value.some(department =>
        department.id !== excludeId && normalize(department.department_name) === normalize(name)
    )

const departmentCodeExists = (code, excludeId = null) =>
    departments.value.some(department =>
        department.id !== excludeId && normalize(department.department_code) === normalize(code)
    )

// -------------------
// REAL-TIME VALIDATION
// -------------------
watch(() => modalDepartment.department_name, (val) => {
    const name = (val || '').trim()
    errors.department_name = !name
        ? ''
        : (departmentNameExists(name, modalDepartment.id) ? 'This department name already exists.' : '')
})

watch(() => modalDepartment.department_code, (val) => {
    const code = (val || '').trim()
    errors.department_code = !code
        ? ''
        : (departmentCodeExists(code, modalDepartment.id) ? 'This department code already exists.' : '')
})

// -------------------
// CAN-SAVE (drives the Save button's disabled state in real time)
// -------------------
const canSave = computed(() => {
    if (isSaving.value) return false

    const name = (modalDepartment.department_name || '').trim()
    const code = (modalDepartment.department_code || '').trim()

    return !!name && !!code && !errors.department_name && !errors.department_code
})

// -------------------
// MODAL ACTIONS
// -------------------
const openAddModal = () => {
    isEdit.value = false;
    Object.assign(modalDepartment, { id: null, department_name: "", department_code: "" });
    Object.assign(errors, { department_name: "", department_code: "" });
    showModal.value = true;
};

const openEditModal = (department) => {
    isEdit.value = true;
    Object.assign(modalDepartment, department);
    Object.assign(errors, { department_name: "", department_code: "" });
    showModal.value = true;
};

// -------------------
// SAVE
// -------------------
const saveDepartment = async () => {
    if (isSaving.value) return

    Object.assign(errors, { department_name: "", department_code: "" })

    const department_name = (modalDepartment.department_name || '').trim()
    const department_code = (modalDepartment.department_code || '').trim()

    if (!department_name) {
        errors.department_name = "Department name is required."
        return
    }

    if (!department_code) {
        errors.department_code = "Department code is required."
        return
    }

    if (departmentNameExists(department_name, modalDepartment.id)) {
        errors.department_name = "This department name already exists."
    }

    if (departmentCodeExists(department_code, modalDepartment.id)) {
        errors.department_code = "This department code already exists."
    }

    if (errors.department_name || errors.department_code) return

    const payload = { department_name, department_code }

    try {
        isSaving.value = true

        if (isEdit.value) {
            await axios.put(`/api/departments/${modalDepartment.id}`, payload)
        } else {
            await axios.post("/api/departments", payload)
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
                        <h2 class="text-2xl font-bold text-gray-600">Departments</h2>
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
                            Add Department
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
                                <th class="px-6 py-3">Department</th>
                                <th class="px-6 py-3">Code</th>
                                <th class="px-6 py-3 w-1">
                                    <div class="flex justify-center">
                                        <Bars3Icon class="size-4" />
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="department in departments" :key="department.id" class="transition">
                                <td class="px-6 py-2 font-medium text-gray-800">
                                    {{ department.department_name }}
                                </td>
                                <td class="px-6 py-2 text-gray-600">
                                    {{ department.department_code }}
                                </td>
                                <td class="px-6 py-2 text-right">
                                    <button
                                        @click="openEditModal(department)"
                                        class="inline-flex items-center justify-center p-2 rounded-md text-blue-600 hover:bg-blue-50"
                                        title="Edit"
                                    >
                                        <PencilSquareIcon class="w-4 h-4" />
                                    </button>
                                </td>
                            </tr>

                            <tr v-if="!loading && departments.length === 0">
                                <td colspan="3" class="py-10 text-center text-gray-500">
                                    No departments found.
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

        <modal v-model="showModal">
            <template #title>
                {{ isEdit ? 'Edit Department' : 'Add Department' }}
            </template>

            <template #close-icon>
                <XMarkIcon class="w-5 h-5" />
            </template>

            <div class="flex flex-col gap-4">
                <div>
                    <label class="text-sm font-medium">Department Name <span class="text-red-500">*</span></label>
                    <input
                        v-model="modalDepartment.department_name"
                        :class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm', errors.department_name ? 'input-error' : '']"
                        placeholder="Enter department name"
                    />
                    <span v-if="errors.department_name" class="text-red-500 text-xs">
                        {{ errors.department_name }}
                    </span>
                </div>

                <div>
                    <label class="text-sm font-medium">Department Code <span class="text-red-500">*</span></label>
                    <input
                        v-model="modalDepartment.department_code"
                        :class="['mt-1 w-full border rounded-lg px-3 py-2 text-sm', errors.department_code ? 'input-error' : '']"
                        placeholder="Enter department code"
                    />
                    <span v-if="errors.department_code" class="text-red-500 text-xs">
                        {{ errors.department_code }}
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
                    @click="saveDepartment"
                    class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg disabled:opacity-50 disabled:cursor-not-allowed"
                    :disabled="isSaving || !canSave"
                >
                    {{ isSaving ? 'Saving...' : 'Save' }}
                </button>
            </template>
        </modal>
    </navigation>
</template>