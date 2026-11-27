<script setup>
import { ref, reactive, computed, watch, onMounted, onBeforeUnmount } from "vue";
import axios from "axios";
import { Bars3Icon, PlusIcon, ExclamationTriangleIcon, XMarkIcon, PencilSquareIcon, ChevronUpDownIcon, CheckIcon, EyeIcon, EyeSlashIcon, KeyIcon } from '@heroicons/vue/24/solid';
import { useTable } from '@/composables/useTable'
import searchbox from '@/composables/searchbox.vue';
import pagination from "@/composables/pagination.vue";
import navigation from "@/components/layouts/navigation.vue";
import modal from "@/components/modal.vue";

// Table data using useTable composable
const {
    items,
    search,
    page,
    perPage,
    total,
    lastPage,
    loading,
    fetchData
} = useTable('/api/employees')

// Modal state
const isSaving = ref(false)
const showModal = ref(false)
const showDeleteModal = ref(false)
const isEdit = ref(false)

const emptyEmployee = () => ({
    id: null,
    employee_name: "",
    position: "",
    department_id: null,
    department_name: "",
    department_code: "",
    username: "",
    email: "",
    password: "",
    role: "",
})
const emptyErrors = () => ({
    employee_name: "",
    position: "",
    department_id: "",
    username: "",
    email: "",
    password: "",
    role: "",
})

const modalEmployee = reactive(emptyEmployee())
const errors = reactive(emptyErrors())

// -------------------
// HELPERS
// -------------------
const normalize = (str) => (str || '').trim().toLowerCase()

const employeeNameExists = (name, excludeId = null) =>
    items.value.some(emp =>
        emp.id !== excludeId && normalize(emp.employee_name) === normalize(name)
    )

const usernameExists = (username, excludeId = null) =>
    items.value.some(emp =>
        emp.id !== excludeId && !!emp.username && normalize(emp.username) === normalize(username)
    )

const emailExists = (email, excludeId = null) =>
    items.value.some(emp =>
        emp.id !== excludeId && !!emp.email && normalize(emp.email) === normalize(email)
    )

const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

// -------------------
// CREDENTIALS (Admin only, shown when the checkbox is ticked)
// -------------------
const DEFAULT_PASSWORD = 'PRCENPRI'
const roles = ['Admin', 'Enduser', 'Purchaser', 'Supervisor']
const currentUser = ref(null)
const showPassword = ref(false)
const hadCredential = ref(false)   // true when the employee being edited already has a login
const withCredentials = ref(false) // the checkbox

const isAdmin = computed(() => normalize(currentUser.value?.role) === 'admin')

// True when the row belongs to the currently logged-in user (can't reset your own password here)
const isSelf = (employee) => {
    if (!currentUser.value) return false
    if (currentUser.value.id != null && employee.id != null) {
        return currentUser.value.id === employee.id
    }
    return !!currentUser.value.username && normalize(currentUser.value.username) === normalize(employee.username)
}

// Fields are shown (and validated / sent) only for Admins who ticked the checkbox
const showCredentials = computed(() => isAdmin.value && withCredentials.value)

const getCurrentUser = async () => {
    try {
        const response = await axios.get('/api/user')
        currentUser.value = response.data.user ?? response.data
    } catch (err) {
        console.error(err)
    }
}

// Password is required when creating a login; when editing an employee that already
// has one, leaving it blank keeps the current password.
const passwordRequired = computed(() => !isEdit.value || !hadCredential.value)

// -------------------
// DEPARTMENTS (searchable dropdown)
// -------------------
const listdepartment = ref([])
const deptSearch = ref('')
const showDeptList = ref(false)
const deptHighlight = ref(0)
const deptBox = ref(null)

const getdepartment = async () => {
    try {
        const response = await axios.get("/api/department_list")
        listdepartment.value = response.data.department
    } catch (err) {
        console.error(err)
    }
}

const filteredDepartments = computed(() => {
    const q = normalize(deptSearch.value)
    // When a department is already selected, show the full list on open
    if (!q || (modalEmployee.department_id && q === normalize(modalEmployee.department_name))) {
        return listdepartment.value
    }
    return listdepartment.value.filter(d => normalize(d.department_name).includes(q))
})

const openDeptList = () => {
    showDeptList.value = true
    deptHighlight.value = 0
}

const onDeptInput = (e) => {
    deptSearch.value = e.target.value
    // Typing invalidates the previous selection until a department is picked again
    modalEmployee.department_id = null
    modalEmployee.department_name = ""
    modalEmployee.department_code = ""
    errors.department_id = ""
    deptHighlight.value = 0
    showDeptList.value = true
}

const selectDepartment = (dept) => {
    modalEmployee.department_id = dept.id
    modalEmployee.department_name = dept.department_name
    modalEmployee.department_code = dept.department_code
    deptSearch.value = dept.department_name
    errors.department_id = ""
    showDeptList.value = false
}

const onDeptKeydown = (e) => {
    if (!showDeptList.value && ['ArrowDown', 'ArrowUp'].includes(e.key)) {
        openDeptList()
        return
    }
    const max = filteredDepartments.value.length - 1
    if (e.key === 'ArrowDown') {
        e.preventDefault()
        deptHighlight.value = Math.min(deptHighlight.value + 1, max)
    } else if (e.key === 'ArrowUp') {
        e.preventDefault()
        deptHighlight.value = Math.max(deptHighlight.value - 1, 0)
    } else if (e.key === 'Enter') {
        e.preventDefault()
        const dept = filteredDepartments.value[deptHighlight.value]
        if (dept) selectDepartment(dept)
    } else if (e.key === 'Escape') {
        showDeptList.value = false
    }
}

// Close the dropdown when clicking outside of it
const onClickOutside = (e) => {
    if (deptBox.value && !deptBox.value.contains(e.target)) {
        showDeptList.value = false
    }
}

onMounted(async () => {
    document.addEventListener('mousedown', onClickOutside)
    await getCurrentUser()
    await fetchData()
    await getdepartment()
})
onBeforeUnmount(() => document.removeEventListener('mousedown', onClickOutside))

// -------------------
// REAL-TIME VALIDATION
// -------------------
watch(() => modalEmployee.employee_name, (val) => {
    const name = (val || '').trim()
    errors.employee_name = !name
        ? ''
        : (employeeNameExists(name, modalEmployee.id) ? 'This employee name already exists.' : '')
})

watch(() => modalEmployee.username, (val) => {
    const username = (val || '').trim()
    errors.username = !username
        ? ''
        : (usernameExists(username, modalEmployee.id) ? 'This username already exists.' : '')
})

// Email is optional: only validated when something is typed
watch(() => modalEmployee.email, (val) => {
    const email = (val || '').trim()
    if (!email) {
        errors.email = ''
    } else if (!emailRegex.test(email)) {
        errors.email = 'Enter a valid email address.'
    } else {
        errors.email = emailExists(email, modalEmployee.id) ? 'This email already exists.' : ''
    }
})

watch(() => modalEmployee.password, (val) => {
    errors.password = val && val.length < 8 ? 'Password must be at least 8 characters.' : ''
})

watch(() => modalEmployee.role, () => { errors.role = "" })

watch(withCredentials, (on) => {
    if (on) {
        // Pre-fill with the default password when a new login is being created;
        // leave blank when editing an existing login (blank keeps the current password).
        if (passwordRequired.value) {
            modalEmployee.password = DEFAULT_PASSWORD
            errors.password = ''
        }
    } else {
        errors.username = ""
        errors.email = ""
        errors.password = ""
        errors.role = ""
        modalEmployee.password = ""
        showPassword.value = false
    }
})

// -------------------
// CAN-SAVE (drives the Save button's disabled state in real time)
// Credentials only count when the checkbox is ticked; email is optional
// -------------------
const canSave = computed(() => {
    if (isSaving.value) return false

    const name = (modalEmployee.employee_name || '').trim()
    const position = (modalEmployee.position || '').trim()

    if (!name || !position || !modalEmployee.department_id || errors.employee_name) return false

    if (showCredentials.value) {
        if (!(modalEmployee.username || '').trim()) return false
        // email is optional
        if (!modalEmployee.role) return false
        if (passwordRequired.value && !modalEmployee.password) return false
        if (errors.username || errors.email || errors.password) return false
    }

    return true
})

// -------------------
// MODAL ACTIONS
// -------------------
const openAddModal = () => {
    isEdit.value = false
    hadCredential.value = false
    withCredentials.value = false
    showPassword.value = false
    Object.assign(modalEmployee, emptyEmployee())
    Object.assign(errors, emptyErrors())
    deptSearch.value = ''
    showDeptList.value = false
    showModal.value = true
}

const openEditModal = (employee) => {
    isEdit.value = true
    hadCredential.value = !!employee.username
    withCredentials.value = false
    showPassword.value = false
    Object.assign(modalEmployee, {
        id: employee.id,
        employee_name: employee.employee_name,
        position: employee.position,
        department_id: employee.department_id,
        department_name: employee.department_name,
        department_code: employee.department_code || '',
        username: employee.username || '',
        email: employee.email || '',
        password: '',
        role: employee.role || '',
    })
    Object.assign(errors, emptyErrors())
    deptSearch.value = employee.department_name || ''
    showDeptList.value = false
    showModal.value = true
}

const closeModal = () => showModal.value = false

// -------------------
// SAVE
// -------------------
const saveEmployee = async () => {
    if (isSaving.value) return

    Object.assign(errors, emptyErrors())

    const employee_name = (modalEmployee.employee_name || '').trim()
    const position = (modalEmployee.position || '').trim()
    const department_id = modalEmployee.department_id

    let hasError = false
    if (!employee_name) { errors.employee_name = "Employee name is required."; hasError = true }
    if (!position) { errors.position = "Position is required."; hasError = true }
    if (!department_id) { errors.department_id = "Department is required."; hasError = true }

    if (showCredentials.value) {
        const username = modalEmployee.username.trim()
        const email = modalEmployee.email.trim()

        if (!username) { errors.username = "Username is required."; hasError = true }
        else if (usernameExists(username, modalEmployee.id)) { errors.username = "This username already exists."; hasError = true }

        // Email is optional: validate only when filled in
        if (email) {
            if (!emailRegex.test(email)) { errors.email = "Enter a valid email address."; hasError = true }
            else if (emailExists(email, modalEmployee.id)) { errors.email = "This email already exists."; hasError = true }
        }

        if (!modalEmployee.role) { errors.role = "Role is required."; hasError = true }

        if (passwordRequired.value && !modalEmployee.password) { errors.password = "Password is required."; hasError = true }
        else if (modalEmployee.password && modalEmployee.password.length < 8) { errors.password = "Password must be at least 8 characters."; hasError = true }
    }

    if (hasError) return

    if (employeeNameExists(employee_name, modalEmployee.id)) {
        errors.employee_name = "This employee name already exists."
        return
    }

    const selectedDept = listdepartment.value.find(d => d.id === department_id)

    const payload = {
        employee_name,
        position,
        department_id,
        department_name: selectedDept ? selectedDept.department_name : modalEmployee.department_name,
        department_code: selectedDept ? selectedDept.department_code : modalEmployee.department_code,
    }

    // Credentials are only sent for Admins who ticked the checkbox
    if (showCredentials.value) {
        payload.username = modalEmployee.username.trim()
        payload.email = modalEmployee.email.trim() || null
        payload.role = modalEmployee.role
        if (modalEmployee.password) payload.password = modalEmployee.password
    }

    try {
        isSaving.value = true

        if (isEdit.value) {
            await axios.put(`/api/employees/${modalEmployee.id}`, payload)
        } else {
            await axios.post('/api/employees', payload)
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
const openDeleteModal = (employee) => {
    modalEmployee.id = employee.id
    modalEmployee.employee_name = employee.employee_name
    showDeleteModal.value = true
}

const closeDeleteModal = () => showDeleteModal.value = false

const deleteEmployee = async () => {
    try {
        await axios.delete(`/api/employees/${modalEmployee.id}`)
        await fetchData()
        showDeleteModal.value = false
    } catch (err) {
        console.error(err)
    }
}

// -------------------
// RESET PASSWORD
// -------------------
const showResetModal = ref(false)
const isResetting = ref(false)
const resetTarget = reactive({ id: null, employee_name: '', isSelf: false })
const resetPassword = ref('')
const resetError = ref('')
const showResetPassword = ref(false)

const openResetModal = (employee) => {
    if (!isAdmin.value || isSelf(employee)) return
    resetTarget.id = employee.id
    resetTarget.employee_name = employee.employee_name
    resetTarget.isSelf = false
    // Pre-fill with the default password; admin can edit it to set a custom one
    resetPassword.value = DEFAULT_PASSWORD
    resetError.value = ''
    showResetPassword.value = false
    showResetModal.value = true
}

const closeResetModal = () => { showResetModal.value = false }

watch(resetPassword, (val) => {
    resetError.value = val && val.length < 8 ? 'Password must be at least 8 characters.' : ''
})

const confirmReset = async () => {
    if (isResetting.value || !isAdmin.value || resetTarget.isSelf) return

    const password = resetPassword.value.trim()
    if (!password) { resetError.value = 'Enter a password.'; return }
    if (password.length < 8) { resetError.value = 'Password must be at least 8 characters.'; return }

    try {
        isResetting.value = true
        await axios.patch(`/api/employees/${resetTarget.id}/reset-password`, { password })
        await fetchData()
        showResetModal.value = false
    } catch (err) {
        if (err.response?.status === 422) {
            resetError.value = err.response.data.errors?.password?.[0] || 'Unable to reset password.'
        } else {
            console.error(err)
        }
    } finally {
        isResetting.value = false
    }
}

const roleClass = (role = '') => {
    const r = String(role).toLowerCase()
    if (r.includes('admin')) return 'bg-purple-50 text-purple-700 ring-purple-200'
    if (r.includes('approver') || r.includes('manager')) return 'bg-amber-50 text-amber-700 ring-amber-200'
    return 'bg-blue-50 text-blue-700 ring-blue-200'
}
</script>

<template>
    <navigation>
        <section class="items-center justify-center py-8 fade-up">
            <div class="bg-white border border-white/20 rounded-2xl shadow-xl max-w-6xl mx-auto">
                <!-- Header -->
                <div class="px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="flex flex-col gap-1">
                        <h2 class="text-2xl font-bold text-gray-600">Employees</h2>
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
                            Add Employee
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
                <div class="bg-white border border-gray-200 rounded-xl shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm text-left">
                            <thead class="bg-gray-50 border-b border-gray-200 sticky top-0 z-10">
                                <tr class="text-gray-500 uppercase text-[11px] font-semibold tracking-wider">
                                    <th class="px-5 py-3">Employee</th>
                                    <th class="px-5 py-3 hidden sm:table-cell">Position</th>
                                    <th class="px-5 py-3 hidden md:table-cell">Department</th>
                                    <th v-if="isAdmin" class="px-5 py-3">Access</th>
                                    <th class="px-5 py-3 w-1 text-center">
                                        <Bars3Icon class="size-4 inline" />
                                    </th>
                                </tr>
                            </thead>

                            <tbody class="divide-y divide-gray-100">
                                <tr
                                    v-for="employee in items"
                                    :key="employee.id"
                                    class="group hover:bg-blue-50/40 transition-colors"
                                >
                                    <!-- Employee -->
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-gray-900 truncate">
                                            {{ employee.employee_name }}
                                        </p>
                                    </td>

                                    <!-- Position -->
                                    <td class="px-5 py-3 text-gray-600 hidden sm:table-cell">
                                        {{ employee.position }}
                                    </td>

                                    <!-- Department -->
                                    <td class="px-5 py-3 text-gray-600 hidden md:table-cell">
                                        {{ employee.department_name }}
                                    </td>

                                    <!-- Access: role (admin only) -->
                                    <td v-if="isAdmin" class="px-5 py-3">
                                        <div v-if="employee.username" class="flex items-center gap-2">
                                            <span
                                                :class="[
                                                    'inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-medium ring-1 ring-inset',
                                                    roleClass(employee.role)
                                                ]"
                                            >
                                                {{ employee.role }}
                                            </span>
                                        </div>
                                        <span v-else class="text-xs text-gray-400 italic">No access</span>
                                    </td>

                                    <!-- Actions -->
                                    <td class="px-5 py-3">
                                        <div class="flex justify-center gap-1">
                                            <button
                                                @click="openEditModal(employee)"
                                                class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-blue-600 hover:bg-blue-50 group-hover:text-blue-600 transition"
                                                title="Edit"
                                            >
                                                <PencilSquareIcon class="w-4 h-4" />
                                            </button>

                                            <button
                                                v-if="isAdmin && employee.username && !isSelf(employee)"
                                                @click="openResetModal(employee)"
                                                class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-amber-600 hover:bg-amber-50 group-hover:text-amber-600 transition"
                                                title="Reset Password"
                                            >
                                                <KeyIcon class="w-4 h-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <!-- Empty state -->
                                <tr v-if="!loading && items.length === 0">
                                    <td :colspan="isAdmin ? 5 : 4" class="py-12 text-center">
                                        <p class="text-gray-500 text-sm">No employees found.</p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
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

        <!-- Add / Edit Modal (teleported to <body> so the navbar can't overlap it) -->
        <Teleport to="body">
            <modal v-model="showModal">
                <!-- Title -->
                <template #title>
                    {{ isEdit ? 'Edit Employee' : 'Add Employee' }}
                </template>

                <!-- Close icon -->
                <template #close-icon>
                    <XMarkIcon class="w-5 h-5" />
                </template>

                <!-- Body (compact two-column layout, scrolls only when credentials are shown) -->
                <div :class="['grid grid-cols-1 sm:grid-cols-2 gap-x-3 gap-y-2.5 px-1', showCredentials ? 'max-h-[60vh] overflow-y-auto' : '']">
                    <!-- Employee Name -->
                    <div>
                        <label class="text-xs font-medium">Employee Name <span class="text-red-500">*</span></label>
                        <input
                            v-model="modalEmployee.employee_name"
                            placeholder="Enter employee name"
                            :class="['mt-0.5 w-full border rounded-lg px-3 py-1.5 text-sm', errors.employee_name ? 'input-error' : '']"
                        />
                        <span v-if="errors.employee_name" class="text-red-500 text-xs">
                            {{ errors.employee_name }}
                        </span>
                    </div>

                    <!-- Position -->
                    <div>
                        <label class="text-xs font-medium">Position <span class="text-red-500">*</span></label>
                        <input
                            v-model="modalEmployee.position"
                            placeholder="Enter position"
                            :class="['mt-0.5 w-full border rounded-lg px-3 py-1.5 text-sm', errors.position ? 'input-error' : '']"
                        />
                        <span v-if="errors.position" class="text-red-500 text-xs">
                            {{ errors.position }}
                        </span>
                    </div>

                    <!-- Department (searchable dropdown) -->
                    <div ref="deptBox" class="relative sm:col-span-2">
                        <label class="text-xs font-medium">Department <span class="text-red-500">*</span></label>
                        <div class="relative">
                            <input
                                :value="deptSearch"
                                @input="onDeptInput"
                                @focus="openDeptList"
                                @click="openDeptList"
                                @keydown="onDeptKeydown"
                                type="text"
                                autocomplete="off"
                                placeholder="Search or select department"
                                :class="['mt-0.5 w-full border rounded-lg pl-3 pr-9 py-1.5 text-sm', errors.department_id ? 'input-error' : '']"
                            />
                            <ChevronUpDownIcon
                                class="w-4 h-4 text-gray-400 absolute right-3 top-1/2 -translate-y-1/4 pointer-events-none"
                            />
                        </div>

                        <ul
                            v-if="showDeptList"
                            class="absolute z-20 mt-1 w-full max-h-40 overflow-y-auto bg-white border rounded-lg shadow-lg text-sm"
                        >
                            <li
                                v-for="(dept, index) in filteredDepartments"
                                :key="dept.id"
                                @mousedown.prevent="selectDepartment(dept)"
                                @mouseenter="deptHighlight = index"
                                :class="[
                                    'px-3 py-1.5 cursor-pointer flex items-center justify-between',
                                    index === deptHighlight ? 'bg-blue-50 text-blue-700' : 'text-gray-700',
                                    dept.id === modalEmployee.department_id ? 'font-semibold' : ''
                                ]"
                            >
                                <span>{{ dept.department_name }}</span>
                                <CheckIcon
                                    v-if="dept.id === modalEmployee.department_id"
                                    class="w-4 h-4 text-blue-600"
                                />
                            </li>

                            <li v-if="filteredDepartments.length === 0" class="px-3 py-1.5 text-gray-500">
                                No department found.
                            </li>
                        </ul>

                        <span v-if="errors.department_id" class="text-red-500 text-xs">
                            {{ errors.department_id }}
                        </span>
                    </div>

                    <!-- Credentials toggle (Admin only) -->
                    <div v-if="isAdmin" class="sm:col-span-2 border-t pt-2.5">
                        <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                            <input
                                type="checkbox"
                                v-model="withCredentials"
                                class="w-4 h-4 rounded border-gray-300 text-blue-600"
                            />
                            <span class="text-sm font-medium text-gray-700">
                                {{ isEdit && hadCredential ? 'Update login credentials' : 'Add login credentials' }}
                            </span>
                        </label>
                        <p v-if="withCredentials && isEdit && hadCredential" class="text-xs text-gray-500 mt-1">
                            Leave the password blank to keep the current one.
                        </p>
                    </div>

                    <!-- Credentials (shown when ticked) -->
                    <template v-if="showCredentials">
                        <!-- Username -->
                        <div>
                            <label class="text-xs font-medium">Username <span class="text-red-500">*</span></label>
                            <input
                                v-model="modalEmployee.username"
                                autocomplete="off"
                                placeholder="Enter username"
                                :class="['mt-0.5 w-full border rounded-lg px-3 py-1.5 text-sm', errors.username ? 'input-error' : '']"
                            />
                            <span v-if="errors.username" class="text-red-500 text-xs">{{ errors.username }}</span>
                        </div>

                        <!-- Email (optional) -->
                        <div>
                            <label class="text-xs font-medium">Email</label>
                            <input
                                v-model="modalEmployee.email"
                                type="email"
                                autocomplete="off"
                                placeholder="Enter email (optional)"
                                :class="['mt-0.5 w-full border rounded-lg px-3 py-1.5 text-sm', errors.email ? 'input-error' : '']"
                            />
                            <span v-if="errors.email" class="text-red-500 text-xs">{{ errors.email }}</span>
                        </div>

                        <!-- Password -->
                        <div>
                            <label class="text-xs font-medium">
                                Password <span v-if="passwordRequired" class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input
                                    v-model="modalEmployee.password"
                                    :type="showPassword ? 'text' : 'password'"
                                    autocomplete="new-password"
                                    :placeholder="passwordRequired ? 'Enter password' : 'New password (optional)'"
                                    :class="['mt-0.5 w-full border rounded-lg pl-3 pr-9 py-1.5 text-sm', errors.password ? 'input-error' : '']"
                                />
                                <button
                                    type="button"
                                    @click="showPassword = !showPassword"
                                    class="absolute right-3 top-1/2 -translate-y-1/4 text-gray-400 hover:text-gray-600"
                                    tabindex="-1"
                                >
                                    <EyeSlashIcon v-if="showPassword" class="w-4 h-4" />
                                    <EyeIcon v-else class="w-4 h-4" />
                                </button>
                            </div>
                            <span v-if="errors.password" class="text-red-500 text-xs">{{ errors.password }}</span>
                            <p v-else-if="passwordRequired" class="text-[9.5px] text-gray-400 mt-0.5">
                                Defaults to {{ DEFAULT_PASSWORD }} — edit to set a custom password.
                            </p>
                        </div>

                        <!-- Role -->
                        <div>
                            <label class="text-xs font-medium">Role <span class="text-red-500">*</span></label>
                            <select
                                v-model="modalEmployee.role"
                                :class="['mt-0.5 w-full border rounded-lg px-3 py-1.5 text-sm bg-white', errors.role ? 'input-error' : '']"
                            >
                                <option value="" disabled>Select role</option>
                                <option v-for="r in roles" :key="r" :value="r">{{ r }}</option>
                            </select>
                            <span v-if="errors.role" class="text-red-500 text-xs">{{ errors.role }}</span>
                        </div>
                    </template>
                </div>

                <!-- Footer -->
                <template #footer>
                    <button
                        @click="showModal = false"
                        class="px-4 py-1.5 text-sm bg-gray-100 rounded-lg"
                        :disabled="isSaving"
                    >
                        Cancel
                    </button>

                    <button
                        @click="saveEmployee"
                        class="px-4 py-1.5 text-sm bg-blue-600 text-white rounded-lg disabled:opacity-50 disabled:cursor-not-allowed"
                        :disabled="isSaving || !canSave"
                    >
                        {{ isSaving ? 'Saving...' : isEdit ? 'Update' : 'Save' }}
                    </button>
                </template>
            </modal>
        </Teleport>

        <!-- Delete Modal -->
        <Teleport to="body">
            <div v-if="showDeleteModal" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/50">
                <div class="bg-white rounded-2xl shadow-lg w-[600px] max-w-[90%] p-6 text-center absolute top-32">
                    <ExclamationTriangleIcon class="w-32 h-32 text-red-600 mx-auto mb-4" />
                    <h3 class="!text-2xl font-bold text-gray-800 mb-4">Confirm Deletion</h3>
                    <p class="text-gray-600 mb-6">
                        Are you sure you want to delete <span class="font-semibold">{{ modalEmployee.employee_name }}</span>?
                    </p>
                    <div class="flex justify-center gap-3">
                        <button @click="closeDeleteModal" class="px-4 py-2 bg-gray-200 rounded hover:bg-gray-300">Cancel</button>
                        <button @click="deleteEmployee" class="px-4 py-2 bg-red-600 text-white rounded hover:bg-red-700">Delete</button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Reset Password Modal -->
        <Teleport to="body">
            <div v-if="showResetModal" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/50">
                <div class="bg-white rounded-2xl shadow-lg w-[420px] max-w-[90%] p-6 absolute top-32">
                    <h3 class="text-lg font-bold text-gray-800 mb-1">Reset Password</h3>
                    <p class="text-sm text-gray-500 mb-4">
                        For <span class="font-semibold">{{ resetTarget.employee_name }}</span>
                    </p>

                    <div class="mb-2">
                        <label class="text-xs font-medium">New Password</label>
                        <div class="relative">
                            <input
                                v-model="resetPassword"
                                :type="showResetPassword ? 'text' : 'password'"
                                autocomplete="new-password"
                                placeholder="Enter new password"
                                :class="['mt-0.5 w-full border rounded-lg pl-3 pr-9 py-1.5 text-sm', resetError ? 'input-error' : '']"
                            />
                            <button
                                type="button"
                                @click="showResetPassword = !showResetPassword"
                                class="absolute right-3 top-1/2 -translate-y-1/4 text-gray-400 hover:text-gray-600"
                                tabindex="-1"
                            >
                                <EyeSlashIcon v-if="showResetPassword" class="w-4 h-4" />
                                <EyeIcon v-else class="w-4 h-4" />
                            </button>
                        </div>
                        <span v-if="resetError" class="text-red-500 text-xs">{{ resetError }}</span>
                        <p v-else class="text-[11px] text-gray-400 mt-0.5">
                            Defaults to {{ DEFAULT_PASSWORD }} — edit to set a custom password.
                        </p>
                    </div>

                    <div class="flex justify-end gap-3 mt-4">
                        <button @click="closeResetModal" class="px-4 py-1.5 text-sm bg-gray-100 rounded-lg" :disabled="isResetting">Cancel</button>
                        <button
                            @click="confirmReset"
                            class="px-4 py-1.5 text-sm bg-amber-600 text-white rounded-lg disabled:opacity-50"
                            :disabled="isResetting || !!resetError || !resetPassword.trim()"
                        >
                            {{ isResetting ? 'Resetting...' : 'Reset Password' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </navigation>
</template>