import { createRouter, createWebHistory } from "vue-router";
import { refreshRole, status, isAdmin, canAdd } from '@/composables/useRole'

import notFound from '../pages/notFound.vue'
import login from '../pages/login.vue'
import home from '../pages/user/dashboard.vue'
import pr_list from '../pages/user/pr/pr_list.vue'
import print_pr from '../pages/user/pr/print_pr.vue'
import item_list from '../pages/user/masterfile/item_list.vue'
import item_add from '../pages/user/masterfile/item_add.vue'
import item_edit from '../pages/user/masterfile/item_edit.vue'
import department_list from '../pages/user/masterfile/department.vue'
import purpose_list from '../pages/user/masterfile/purpose.vue'
import enduse_list from '../pages/user/masterfile/enduse.vue'
import employee_list from '../pages/user/masterfile/employee.vue'
import uom_list from '../pages/user/masterfile/uom.vue'
import users_list from '../pages/user/masterfile/users.vue'
import category_list from '../pages/user/masterfile/category.vue'
import qualifier_list from '../pages/user/masterfile/qualifier.vue'
import company_list from '../pages/user/masterfile/company.vue'
import signatories from '../pages/user/masterfile/signatories.vue'

// logged-in users only
const auth = { requiresAuth: true }

const routes = [
    { path: '/', name: 'login', component: login },

    { path: '/create_pr', name: 'home', component: home, meta: auth },
    { path: '/print_pr/:id', component: print_pr, props: true, meta: auth },
    { path: '/pr_list', component: pr_list, meta: auth },

    { path: '/masterfile/items', component: item_list, meta: auth },
    {
        path: '/masterfile/items/add',
        component: item_add,
        meta: { requiresAuth: true, need: 'add', module: 'items', back: '/masterfile/items' }
    },
    // read-only for non-admins (handled inside the page)
    { path: '/masterfile/items/edit/:id', component: item_edit, props: true, meta: auth },

    { path: '/masterfile/department', component: department_list, meta: auth },
    { path: '/masterfile/purpose', component: purpose_list, meta: auth },
    { path: '/masterfile/enduse', component: enduse_list, meta: auth },
    { path: '/masterfile/employee', component: employee_list, meta: auth },
    { path: '/masterfile/uom', component: uom_list, meta: auth },
    { path: '/masterfile/users', component: users_list, meta: auth },
    { path: '/masterfile/qualifier', component: qualifier_list, meta: auth },
    { path: '/masterfile/category', component: category_list, meta: auth },
    { path: '/masterfile/company', component: company_list, meta: auth },
    { path: '/masterfile/signatories', component: signatories, meta: auth },

    { path: '/login', redirect: { name: 'login' } },
    { path: '/:pathMatch(.*)*', name: 'notFound', component: notFound }
]

const router = createRouter({
    history: createWebHistory(),
    routes
})

router.beforeEach(async (to) => {
    if (!to.meta.requiresAuth) return true

    // asks the server for the role, so localStorage can't fake it
    await refreshRole()
    if (status.value === 'unauthenticated') return { name: 'login' }

    if (to.meta.need === 'add' && !canAdd(to.meta.module)) return to.meta.back
    if (to.meta.need === 'manage' && !isAdmin.value) return to.meta.back || { name: 'home' }
    return true
})

export default router