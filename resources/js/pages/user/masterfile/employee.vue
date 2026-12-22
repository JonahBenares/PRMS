<script setup>
import { ref, reactive, computed, watch, onMounted, onBeforeUnmount } from "vue";
import axios from "axios";
import { Bars3Icon, PlusIcon, XMarkIcon, PencilSquareIcon, ChevronUpDownIcon, ChevronDownIcon, CheckIcon, EyeIcon, EyeSlashIcon, KeyIcon } from '@heroicons/vue/24/solid';
import searchbox from '@/composables/searchbox.vue';
import pagination from "@/composables/pagination.vue";
import navigation from "@/components/layouts/navigation.vue";
import modal from "@/components/modal.vue";

// -------------------
// ROLES: admin = everything. power user and user = view only.
// -------------------
const DEFAULT_PASSWORD = 'PRCENPRI'
const roles = ['Admin', 'Power User', 'User']
const currentUser = ref(null)

const normalize = (str) => (str || '').trim().toLowerCase()
const isAdmin = computed(() => normalize(currentUser.value?.role) === 'admin')

const getCurrentUser = async () => {
    try {
        const response = await axios.get('/api/user')
        currentUser.value = response.data.user ?? response.data
    } catch (err) {
        console.error(err)
    }
}

// -------------------
// TABLE + SORTING
// -------------------
const items = ref([])
const search = ref('')
const page = ref(1)
const perPage = ref(10)
const total = ref(0)
const lastPage = ref(0)
const loading = ref(false)

const sortBy = ref('')
const sortDir = ref('asc')

const columns = computed(() => [
    { key: 'employee_name', label: 'Employee', class: '' },
    { key: 'position', label: 'Position', class: 'hidden sm:table-cell' },
    { key: 'department_name', label: 'Department', class: 'hidden md:table-cell' },
    ...(isAdmin.value ? [{ key: 'role', label: 'Access', class: '' }] : []),
])
const colCount = computed(() => columns.value.length + (isAdmin.value ? 1 : 0))

const toggleSort = (key) => {
    if (sortBy.value === key) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc'
    } else {
        sortBy.value = key
        sortDir.value = 'asc'
    }
}

let controller = null
let searchTimer = null

const fetchData = async () => {
    controller?.abort()
    const current = (controller = new AbortController())
    loading.value = true

    try {
        const { data } = await axios.get('/api/employees', {
            params: {
                page: page.value,
                per_page: perPage.value,
                search: search.value.trim(),
                sort_by: sortBy.value,
                sort_dir: sortDir.value
            },
            signal: current.signal
        })

        items.value = data.data
        total.value = data.total
        lastPage.value = data.last_page

        if (page.value > data.last_page) page.value = data.last_page
    } catch (err) {
        if (axios.isCancel(err)) return
        console.error(err)
        items.value = []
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

// -------------------
// MODAL STATE
// -------------------
const isSaving = ref(false)
const showModal = ref(false)
const isEdit = ref(false)
const showPassword = ref(false)
const hadCredential = ref(false)   // the employee being edited already has a login
const withCredentials = ref(false) // the checkbox

const emptyEmployee = () => ({
    id: null, employee_name: "", position: "", department_id: null,
    username: "", email: "", password: "", role: "",
})
const emptyErrors = () => ({
    employee_name: "", position: "", department_id: "",
    username: "", email: "", password: "", role: "",
})

const modalEmployee = reactive(emptyEmployee())
const errors = reactive(emptyErrors())

const showCredentials = computed(() => isAdmin.value && withCredentials.value)
const passwordRequired = computed(() => !isEdit.value || !hadCredential.value)

// -------------------
// HELPERS
// -------------------
const valueExists = (field, value, excludeId = null) =>
    items.value.some(emp =>
        emp.id !== excludeId && !!emp[field] && normalize(emp[field]) === normalize(value)
    )

const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

const isSelf = (employee) => {
    if (!currentUser.value) return false
    if (currentUser.value.id != null && employee.id != null) {
        return currentUser.value.id === employee.id
    }
    return !!currentUser.value.username && normalize(currentUser.value.username) === normalize(employee.username)
}

// -------------------
// DEPARTMENTS (searchable dropdown: name + company + location)
// -------------------
const listdepartment = ref([])
const deptSearch = ref('')
const showDeptList = ref(false)
const deptHighlight = ref(0)
const deptBox = ref(null)

const getdepartment = async () => {
    try {
        const response = await axios.get('/api/department_list')
        listdepartment.value = response.data.department
    } catch (err) {
        console.error(err)
    }
}

const companyLabel = (dept) =>
    [dept?.company?.company_name, dept?.location?.location].filter(Boolean).join(' — ')

const selectedDepartment = computed(() =>
    listdepartment.value.find(d => d.id === modalEmployee.department_id) ?? null
)

const filteredDepartments = computed(() => {
    const words = normalize(deptSearch.value).split(/\s+/).filter(Boolean)

    // a department is already selected -> show the full list on open
    if (!words.length || deptSearch.value === selectedDepartment.value?.department_name) {
        return listdepartment.value
    }

    // every word must match the department, company or location
    return listdepartment.value.filter(d => {
        const text = normalize(`${d.department_name} ${companyLabel(d)}`)
        return words.every(w => text.includes(w))
    })
})

const openDeptList = () => {
    showDeptList.value = true
    deptHighlight.value = 0
}

const onDeptInput = (e) => {
    deptSearch.value = e.target.value
    modalEmployee.department_id = null // typing clears the previous pick
    errors.department_id = ""
    openDeptList()
}

const selectDepartment = (dept) => {
    modalEmployee.department_id = dept.id
    deptSearch.value = dept.department_name
    errors.department_id = ""
    showDeptList.value = false
}

const onDeptKeydown = (e) => {
    if (!showDeptList.value && ['ArrowDown', 'ArrowUp'].includes(e.key)) return openDeptList()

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
        if (showDeptList.value && dept) selectDepartment(dept)
    } else if (e.key === 'Escape') {
        showDeptList.value = false
    }
}

const onClickOutside = (e) => {
    if (deptBox.value && !deptBox.value.contains(e.target)) showDeptList.value = false
}

onMounted(async () => {
    document.addEventListener('mousedown', onClickOutside)
    await getCurrentUser()
    fetchData()
    if (isAdmin.value) getdepartment()
})
onBeforeUnmount(() => {
    document.removeEventListener('mousedown', onClickOutside)
    clearTimeout(searchTimer)
    controller?.abort()
})

// -------------------
// REAL-TIME VALIDATION
// -------------------
watch(() => modalEmployee.employee_name, (val) => {
    errors.employee_name = normalize(val) && valueExists('employee_name', val, modalEmployee.id)
        ? 'This employee name already exists.' : ''
})

watch(() => modalEmployee.username, (val) => {
    errors.username = normalize(val) && valueExists('username', val, modalEmployee.id)
        ? 'This username already exists.' : ''
})

// email is optional: only checked when typed
watch(() => modalEmployee.email, (val) => {
    const email = (val || '').trim()
    if (!email) errors.email = ''
    else if (!emailRegex.test(email)) errors.email = 'Enter a valid email address.'
    else errors.email = valueExists('email', email, modalEmployee.id) ? 'This email already exists.' : ''
})

watch(() => modalEmployee.password, (val) => {
    errors.password = val && val.length < 8 ? 'Password must be at least 8 characters.' : ''
})

watch(() => modalEmployee.role, () => { errors.role = "" })

watch(withCredentials, (on) => {
    if (on) {
        if (passwordRequired.value) modalEmployee.password = DEFAULT_PASSWORD
    } else {
        Object.assign(errors, { username: "", email: "", password: "", role: "" })
        modalEmployee.password = ""
        showPassword.value = false
    }
})

const canSave = computed(() => {
    if (isSaving.value || !isAdmin.value) return false

    const { employee_name, position, department_id, username, role, password } = modalEmployee

    if (!normalize(employee_name) || !normalize(position) || !department_id || errors.employee_name) return false

    if (showCredentials.value) {
        if (!normalize(username) || !role) return false
        if (passwordRequired.value && !password) return false
        if (errors.username || errors.email || errors.password) return false
    }

    return true
})

// -------------------
// MODAL ACTIONS
// -------------------
const resetModalState = () => {
    withCredentials.value = false
    showPassword.value = false
    showDeptList.value = false
    Object.assign(errors, emptyErrors())
}

const openAddModal = () => {
    if (!isAdmin.value) return
    isEdit.value = false
    hadCredential.value = false
    resetModalState()
    Object.assign(modalEmployee, emptyEmployee())
    deptSearch.value = ''
    showModal.value = true
}

const openEditModal = (employee) => {
    if (!isAdmin.value) return
    isEdit.value = true
    hadCredential.value = !!employee.username
    resetModalState()
    Object.assign(modalEmployee, {
        id: employee.id,
        employee_name: employee.employee_name,
        position: employee.position,
        department_id: employee.department_id,
        username: employee.username || '',
        email: employee.email || '',
        password: '',
        role: employee.role || '',
    })
    deptSearch.value = employee.department_name || ''
    showModal.value = true
}

// -------------------
// SAVE
// -------------------
const saveEmployee = async () => {
    if (!canSave.value) return

    const payload = {
        employee_name: modalEmployee.employee_name.trim(),
        position: modalEmployee.position.trim(),
        department_id: modalEmployee.department_id,
    }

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
                if (key in errors) errors[key] = backendErrors[key][0]
            })
        } else {
            console.error(err)
            alert(err.response?.data?.message || 'Failed to save employee')
        }
    } finally {
        isSaving.value = false
    }
}

// -------------------
// RESET PASSWORD (admin)
// -------------------
const showResetModal = ref(false)
const isResetting = ref(false)
const resetTarget = reactive({ id: null, employee_name: '' })
const resetPassword = ref('')
const resetError = ref('')
const showResetPassword = ref(false)

const openResetModal = (employee) => {
    if (!isAdmin.value || isSelf(employee)) return
    Object.assign(resetTarget, { id: employee.id, employee_name: employee.employee_name })
    resetPassword.value = DEFAULT_PASSWORD
    resetError.value = ''
    showResetPassword.value = false
    showResetModal.value = true
}

watch(resetPassword, (val) => {
    resetError.value = val && val.length < 8 ? 'Password must be at least 8 characters.' : ''
})

const confirmReset = async () => {
    if (isResetting.value || !isAdmin.value) return

    const password = resetPassword.value.trim()
    if (password.length < 8) { resetError.value = 'Password must be at least 8 characters.'; return }

    try {
        isResetting.value = true
        await axios.patch(`/api/employees/${resetTarget.id}/reset-password`, { password })
        await fetchData()
        showResetModal.value = false
    } catch (err) {
        resetError.value = err.response?.data?.errors?.password?.[0]
            || err.response?.data?.message
            || 'Unable to reset password.'
    } finally {
        isResetting.value = false
    }
}

const roleClass = (role = '') =>
    String(role).toLowerCase() === 'admin' ? 'bg-purple-50 text-purple-700 ring-purple-200'
        : 'bg-blue-50 text-blue-700 ring-blue-200'
</script>

<template>
    <navigation>
        <section class="items-center justify-center py-8 fade-up">
            <div class="bg-white border border-white/20 rounded-2xl shadow-xl max-w-6xl mx-auto">
                <!-- Header -->
                <div class="px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <h2 class="text-2xl font-bold text-gray-600">Employees</h2>

                    <div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full sm:w-auto">
                        <div class="flex-1 sm:flex-none w-full sm:w-96">
                            <searchbox v-model="search" />
                        </div>

                        <button v-if="isAdmin" @click="openAddModal"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg shadow hover:bg-blue-700 transition">
                            <PlusIcon class="w-4 h-4" />
                            Add Employee
                        </button>
                    </div>
                </div>

                <div class="border-b">
                    <pagination :page="page" :per-page="perPage" :last-page="lastPage" :total="total"
                        @update:page="page = $event" @update:perPage="perPage = $event" />
                </div>

                <!-- Table -->
                <div :class="['overflow-x-auto transition-opacity', loading && items.length ? 'opacity-60' : '']">
                    <table class="min-w-full text-sm text-left">
                        <thead class="bg-gray-50 border-b border-gray-200 sticky top-0 z-10">
                            <tr class="text-gray-500 uppercase text-[11px] font-semibold tracking-wider">
                                <th v-for="col in columns" :key="col.key" :class="['px-5 py-3', col.class]"
                                    :aria-sort="sortBy === col.key ? (sortDir === 'asc' ? 'ascending' : 'descending') : 'none'">
                                    <button type="button" @click="toggleSort(col.key)"
                                        class="inline-flex items-center gap-1 uppercase font-semibold hover:text-blue-600">
                                        {{ col.label }}
                                        <ChevronDownIcon :class="['w-3 h-3 transition',
                                            sortBy === col.key ? 'text-blue-600' : 'opacity-30',
                                            sortBy === col.key && sortDir === 'asc' ? 'rotate-180' : '']" />
                                    </button>
                                </th>
                                <th v-if="isAdmin" class="px-5 py-3 w-1 text-center">
                                    <Bars3Icon class="size-4 inline" />
                                </th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="employee in items" :key="employee.id"
                                class="group hover:bg-blue-50/40 transition-colors">
                                <td class="px-5 py-3 font-medium text-gray-900">{{ employee.employee_name }}</td>
                                <td class="px-5 py-3 text-gray-600 hidden sm:table-cell">{{ employee.position }}</td>
                                <td class="px-5 py-3 text-gray-600 hidden md:table-cell">{{ employee.department_name }}</td>

                                <td v-if="isAdmin" class="px-5 py-3">
                                    <span v-if="employee.username"
                                        :class="['inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-medium ring-1 ring-inset', roleClass(employee.role)]">
                                        {{ employee.role }}
                                    </span>
                                    <span v-else class="text-xs text-gray-400 italic">No access</span>
                                </td>

                                <td v-if="isAdmin" class="px-5 py-3">
                                    <div class="flex justify-center gap-1">
                                        <button @click="openEditModal(employee)" title="Edit"
                                            class="p-2 rounded-md text-blue-600 hover:bg-blue-50">
                                            <PencilSquareIcon class="w-4 h-4" />
                                        </button>
                                        <button v-if="employee.username && !isSelf(employee)"
                                            @click="openResetModal(employee)" title="Reset Password"
                                            class="p-2 rounded-md text-amber-600 hover:bg-amber-50">
                                            <KeyIcon class="w-4 h-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="loading && !items.length">
                                <td :colspan="colCount" class="py-12 text-center text-gray-400">Loading...</td>
                            </tr>
                            <tr v-if="!loading && !items.length">
                                <td :colspan="colCount" class="py-12 text-center text-gray-500">No employees found.</td>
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

        <!-- Add / Edit Modal -->
        <Teleport to="body">
            <modal v-model="showModal">
                <template #title>
                    {{ isEdit ? 'Edit Employee' : 'Add Employee' }}
                </template>

                <template #close-icon>
                    <XMarkIcon class="w-5 h-5" />
                </template>

                <div :class="['grid grid-cols-1 sm:grid-cols-2 gap-x-3 gap-y-2.5 px-1', showCredentials ? 'max-h-[60vh] overflow-y-auto' : '']">
                    <div>
                        <label class="text-xs font-medium">Employee Name <span class="text-red-500">*</span></label>
                        <input v-model="modalEmployee.employee_name" placeholder="Enter employee name"
                            :class="['mt-0.5 w-full border rounded-lg px-3 py-1.5 text-sm', errors.employee_name ? 'input-error' : '']" />
                        <span v-if="errors.employee_name" class="text-red-500 text-xs">{{ errors.employee_name }}</span>
                    </div>

                    <div>
                        <label class="text-xs font-medium">Position <span class="text-red-500">*</span></label>
                        <input v-model="modalEmployee.position" placeholder="Enter position"
                            :class="['mt-0.5 w-full border rounded-lg px-3 py-1.5 text-sm', errors.position ? 'input-error' : '']" />
                        <span v-if="errors.position" class="text-red-500 text-xs">{{ errors.position }}</span>
                    </div>

                    <!-- Department (searchable dropdown) -->
                    <div ref="deptBox" class="relative sm:col-span-2">
                        <label class="text-xs font-medium">Department <span class="text-red-500">*</span></label>
                        <div class="relative">
                            <input :value="deptSearch" @input="onDeptInput" @focus="openDeptList" @click="openDeptList"
                                @keydown="onDeptKeydown" type="text" autocomplete="off"
                                placeholder="Search department, company or location"
                                :class="['mt-0.5 w-full border rounded-lg pl-3 pr-9 py-1.5 text-sm', errors.department_id ? 'input-error' : '']" />
                            <ChevronUpDownIcon
                                class="w-4 h-4 text-gray-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        </div>

                        <!-- company and location of the picked department -->
                        <p v-if="selectedDepartment" class="text-xs text-gray-500 mt-0.5">
                            {{ companyLabel(selectedDepartment) }}
                        </p>

                        <ul v-if="showDeptList"
                            class="absolute z-20 mt-1 w-full max-h-48 overflow-y-auto bg-white border rounded-lg shadow-lg text-sm">
                            <li v-for="(dept, index) in filteredDepartments" :key="dept.id"
                                @mousedown.prevent="selectDepartment(dept)" @mouseenter="deptHighlight = index"
                                :class="['px-3 py-1.5 cursor-pointer flex items-center justify-between gap-2',
                                    index === deptHighlight ? 'bg-blue-50' : '']">
                                <span class="flex flex-col">
                                    <span class="font-medium text-gray-800">{{ dept.department_name }}</span>
                                    <span class="text-xs text-gray-500">{{ companyLabel(dept) }}</span>
                                </span>
                                <CheckIcon v-if="dept.id === modalEmployee.department_id"
                                    class="w-4 h-4 shrink-0 text-blue-600" />
                            </li>

                            <li v-if="!filteredDepartments.length" class="px-3 py-1.5 text-gray-500">
                                No department found.
                            </li>
                        </ul>

                        <span v-if="errors.department_id" class="text-red-500 text-xs">{{ errors.department_id }}</span>
                    </div>

                    <!-- Credentials toggle -->
                    <div v-if="isAdmin" class="sm:col-span-2 border-t pt-2.5">
                        <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                            <input type="checkbox" v-model="withCredentials"
                                class="w-4 h-4 rounded border-gray-300 text-blue-600" />
                            <span class="text-sm font-medium text-gray-700">
                                {{ isEdit && hadCredential ? 'Update login credentials' : 'Add login credentials' }}
                            </span>
                        </label>
                        <p v-if="withCredentials && isEdit && hadCredential" class="text-xs text-gray-500 mt-1">
                            Leave the password blank to keep the current one.
                        </p>
                    </div>

                    <template v-if="showCredentials">
                        <div>
                            <label class="text-xs font-medium">Username <span class="text-red-500">*</span></label>
                            <input v-model="modalEmployee.username" autocomplete="off" placeholder="Enter username"
                                :class="['mt-0.5 w-full border rounded-lg px-3 py-1.5 text-sm', errors.username ? 'input-error' : '']" />
                            <span v-if="errors.username" class="text-red-500 text-xs">{{ errors.username }}</span>
                        </div>

                        <div>
                            <label class="text-xs font-medium">Email</label>
                            <input v-model="modalEmployee.email" type="email" autocomplete="off"
                                placeholder="Enter email (optional)"
                                :class="['mt-0.5 w-full border rounded-lg px-3 py-1.5 text-sm', errors.email ? 'input-error' : '']" />
                            <span v-if="errors.email" class="text-red-500 text-xs">{{ errors.email }}</span>
                        </div>

                        <div>
                            <label class="text-xs font-medium">
                                Password <span v-if="passwordRequired" class="text-red-500">*</span>
                            </label>
                            <div class="relative">
                                <input v-model="modalEmployee.password" :type="showPassword ? 'text' : 'password'"
                                    autocomplete="new-password"
                                    :placeholder="passwordRequired ? 'Enter password' : 'New password (optional)'"
                                    :class="['mt-0.5 w-full border rounded-lg pl-3 pr-9 py-1.5 text-sm', errors.password ? 'input-error' : '']" />
                                <button type="button" @click="showPassword = !showPassword" tabindex="-1"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                                    <EyeSlashIcon v-if="showPassword" class="w-4 h-4" />
                                    <EyeIcon v-else class="w-4 h-4" />
                                </button>
                            </div>
                            <span v-if="errors.password" class="text-red-500 text-xs">{{ errors.password }}</span>
                            <p v-else-if="passwordRequired" class="text-[10px] text-gray-400 mt-0.5">
                                Defaults to {{ DEFAULT_PASSWORD }} — edit to set a custom password.
                            </p>
                        </div>

                        <div>
                            <label class="text-xs font-medium">Role <span class="text-red-500">*</span></label>
                            <select v-model="modalEmployee.role"
                                :class="['mt-0.5 w-full border rounded-lg px-3 py-1.5 text-sm bg-white', errors.role ? 'input-error' : '']">
                                <option value="" disabled>Select role</option>
                                <option v-for="r in roles" :key="r" :value="r">{{ r }}</option>
                            </select>
                            <span v-if="errors.role" class="text-red-500 text-xs">{{ errors.role }}</span>
                        </div>
                    </template>
                </div>

                <template #footer>
                    <button @click="showModal = false" :disabled="isSaving"
                        class="px-4 py-1.5 text-sm bg-gray-100 rounded-lg">
                        Cancel
                    </button>

                    <button @click="saveEmployee" :disabled="!canSave"
                        class="px-4 py-1.5 text-sm bg-blue-600 text-white rounded-lg disabled:opacity-50 disabled:cursor-not-allowed">
                        {{ isSaving ? 'Saving...' : isEdit ? 'Update' : 'Save' }}
                    </button>
                </template>
            </modal>
        </Teleport>

        <!-- Reset Password Modal -->
        <Teleport to="body">
            <div v-if="showResetModal" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/50">
                <div class="bg-white rounded-2xl shadow-lg w-[420px] max-w-[90%] p-6 absolute top-32">
                    <h3 class="text-lg font-bold text-gray-800 mb-1">Reset Password</h3>
                    <p class="text-sm text-gray-500 mb-4">
                        For <span class="font-semibold">{{ resetTarget.employee_name }}</span>
                    </p>

                    <label class="text-xs font-medium">New Password</label>
                    <div class="relative">
                        <input v-model="resetPassword" :type="showResetPassword ? 'text' : 'password'"
                            autocomplete="new-password" placeholder="Enter new password"
                            :class="['mt-0.5 w-full border rounded-lg pl-3 pr-9 py-1.5 text-sm', resetError ? 'input-error' : '']" />
                        <button type="button" @click="showResetPassword = !showResetPassword" tabindex="-1"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                            <EyeSlashIcon v-if="showResetPassword" class="w-4 h-4" />
                            <EyeIcon v-else class="w-4 h-4" />
                        </button>
                    </div>
                    <span v-if="resetError" class="text-red-500 text-xs">{{ resetError }}</span>

                    <div class="flex justify-end gap-3 mt-4">
                        <button @click="showResetModal = false" :disabled="isResetting"
                            class="px-4 py-1.5 text-sm bg-gray-100 rounded-lg">
                            Cancel
                        </button>
                        <button @click="confirmReset" :disabled="isResetting || !!resetError || !resetPassword.trim()"
                            class="px-4 py-1.5 text-sm bg-amber-600 text-white rounded-lg disabled:opacity-50">
                            {{ isResetting ? 'Resetting...' : 'Reset Password' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </navigation>
</template>