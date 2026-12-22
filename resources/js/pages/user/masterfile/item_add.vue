<script setup>
import { ref, computed, watch, onMounted, nextTick } from "vue";
import axios from "axios";
import { XMarkIcon, PlusIcon, ChevronDownIcon } from "@heroicons/vue/24/solid";
import navigation from "@/components/layouts/navigation.vue";
import pageCard from "@/components/card.vue";
import { useRouter } from "vue-router";

const router = useRouter();
const goBack = () => router.push("/masterfile/items");

/* ------------------- ACCESS CHECK (any logged-in user) ------------------- */
const isAuthorized = ref(false);
const isAdmin = ref(false);

const verifyAccess = async () => {
	const token = localStorage.getItem('token');

	// no session: go to login
	if (!token) {
		router.replace('/');
		return false;
	}

	try {
		// always ask the server, so the role can't be faked from localStorage
		const res = await axios.get('/api/dashboard', {
			headers: {
				Authorization: `Bearer ${token}`,
				Accept: 'application/json'
			}
		});

		const role = String(res.data.role || '').toLowerCase();
		localStorage.setItem('role', res.data.role || '');

		// admin: saved as approved. everyone else: saved as pending approval
		isAdmin.value = role === 'admin';
		isAuthorized.value = true;
		return true;

	} catch (error) {
		// 401 / 403 / anything else: treat as no valid session
		localStorage.removeItem('token');
		localStorage.removeItem('first_name');
		localStorage.removeItem('role');
		router.replace('/');
		return false;
	}
};

/* ------------------- STATE ------------------- */
const subCategories = ref([]);
const selectedSubCategory = ref(null);
const categoryName = ref("");
const itemDescription = ref("");
const isSaving = ref(false);

const itemCode = ref("");
const variants = ref([]);
let variantUid = 0;

/* ---------------- SUB CATEGORY: SEARCHABLE DROPDOWN ---------------- */
const subCategorySearch = ref("");
const showSubCategoryDropdown = ref(false);

const filteredSubCategories = computed(() => {
	const q = subCategorySearch.value.trim().toLowerCase();
	if (!q) return subCategories.value;

	// Showing the selected value? List everything so the user can switch.
	if (selectedSubCategory.value && q === selectedSubCategory.value.sub_cat_name.toLowerCase()) {
		return subCategories.value;
	}

	return subCategories.value.filter(sub =>
		sub.sub_cat_name.toLowerCase().includes(q)
	);
});

const openSubCategoryDropdown = () => {
	showSubCategoryDropdown.value = true;
};

const selectSubCategory = (sub) => {
	selectedSubCategory.value = sub;
	categoryName.value = sub.category_name;
	subCategorySearch.value = sub.sub_cat_name;
	showSubCategoryDropdown.value = false;
};

// Editing the text away from the selected item clears the selection
watch(subCategorySearch, (val) => {
	if (selectedSubCategory.value && val !== selectedSubCategory.value.sub_cat_name) {
		selectedSubCategory.value = null;
		categoryName.value = "";
	}
});

/* ---------------- FETCH INITIAL CODES ---------------- */
const fetchNextCodes = async () => {
	try {
		const res = await axios.get("/api/items/last_series");
		itemCode.value = res.data.item_code;
		variants.value = [];
	} catch (error) {
		console.error("Error fetching next codes:", error);
	}
};

onMounted(async () => {
	// any logged-in user can add; no session -> login
	if (!(await verifyAccess())) return;

	try {
		const res = await axios.get("/api/subcategories");
		subCategories.value = res.data;
		await fetchNextCodes();
	} catch (error) {
		console.error("Error loading subcategories:", error);
	}
});

/* ---------------- ITEM DESCRIPTION: REAL-TIME DUPLICATE CHECK ---------------- */
const hasItemDescription = computed(() => itemDescription.value.trim() !== "");
const descriptionExists = ref(false);
const checkingDescription = ref(false);
let descTimer = null;

watch(itemDescription, (val) => {
	clearTimeout(descTimer);
	descriptionExists.value = false;

	const q = val.trim();
	if (!q) {
		checkingDescription.value = false;
		return;
	}

	checkingDescription.value = true;
	descTimer = setTimeout(async () => {
		try {
			const res = await axios.get("/api/items/check_description", {
				params: { description: q }
			});
			// ignore stale responses
			if (itemDescription.value.trim() === q) {
				descriptionExists.value = !!res.data.exists;
			}
		} catch (error) {
			console.error("Error checking description:", error);
		} finally {
			if (itemDescription.value.trim() === q) {
				checkingDescription.value = false;
			}
		}
	}, 400);
});

/* ---------------- RED HIGHLIGHT: REQUIRED FIELDS REMOVED AFTER ADDING VARIANTS ---------------- */
const hasVariants = computed(() => variants.value.length > 0);
const subCategoryError = computed(() => hasVariants.value && !selectedSubCategory.value);
const descriptionError = computed(() => hasVariants.value && !hasItemDescription.value);

/* ------------------- VARIANT FIELD DEFINITIONS ------------------- */
// Order here = order shown in the form.
// span: Material and Rating take 2 columns each so the last row is as wide as the others.
const fieldDefs = [
	{ key: "partNo", label: "Part No" },
	{ key: "partNoSemt", label: "Part No SEMT" },
	{ key: "partNoNkk", label: "Part No NKK" },
	{ key: "partNoNiigata", label: "Part No Niigata" },
	{ key: "type", label: "Type" },
	{ key: "model", label: "Model" },
	{ key: "size", label: "Size" },
	{ key: "color", label: "Color" },
	{ key: "material", label: "Material", span: "md:col-span-2" },
	{ key: "rating", label: "Rating", span: "md:col-span-2" }
];

// Fields that must be unique across the variants of one item.
// Remove a key here if it is allowed to repeat.
const uniqueFields = [
	"partNo", "partNoSemt", "partNoNkk", "partNoNiigata",
	"type", "model", "size", "color", "material", "rating", "otherSpecs"
];

// Type and Model may repeat as long as the Color is different.
// They only count as duplicates when the Color is the same too.
const colorScopedFields = ["type", "model"];

const norm = (val) => (val || "").toString().trim().toLowerCase();

// Value used to compare one field between variants (null = empty, never a duplicate)
const dupKey = (v, field) => {
	const val = norm(v[field]);
	if (!val) return null;
	return colorScopedFields.includes(field) ? `${val}||${norm(v.color)}` : val;
};

const dupMessage = (field) =>
	colorScopedFields.includes(field)
		? "Already used with the same color in another variant."
		: "Already used in another variant.";

/* ------------------- VARIANTS ------------------- */
const canAddVariant = computed(() =>
	hasItemDescription.value && !!selectedSubCategory.value
);

const makeVariantCode = (i) =>
	itemCode.value + "-" + String(i + 1).padStart(3, "0");

const addVariant = () => {
	if (!canAddVariant.value) return;

	// accordion style: collapse the others, open the new one
	variants.value.forEach(v => (v.expanded = false));

	const uid = ++variantUid;
	variants.value.push({
		uid,
		expanded: true,
		variant_item_code: makeVariantCode(variants.value.length),
		partNo: "",
		partNoSemt: "",
		partNoNkk: "",
		partNoNiigata: "",
		type: "",
		model: "",
		size: "",
		color: "",
		material: "",
		rating: "",
		otherSpecs: "",
		images: [{ url: "" }, { url: "" }, { url: "" }]
	});

	nextTick(() => {
		document.getElementById(`variant-${uid}`)
			?.scrollIntoView({ behavior: "smooth", block: "nearest" });
	});
};

const deleteVariant = (index) => {
	variants.value.splice(index, 1);
	variants.value.forEach((v, i) => {
		v.variant_item_code = makeVariantCode(i);
	});
};

const toggleVariant = (variant) => {
	variant.expanded = !variant.expanded;
};

const allExpanded = computed(() =>
	variants.value.length > 0 && variants.value.every(v => v.expanded)
);

const toggleAll = () => {
	const open = !allExpanded.value;
	variants.value.forEach(v => (v.expanded = open));
};

// Empty = no text value in any field (images don't count as a description)
const isVariantEmpty = (v) =>
	![
		v.partNo, v.partNoSemt, v.partNoNkk, v.partNoNiigata,
		v.type, v.model, v.size, v.color,
		v.material, v.rating, v.otherSpecs
	].some(f => f && f.toString().trim() !== "");

/* ------------------- PER-FIELD DUPLICATE CHECK ------------------- */
// One Set of duplicated field keys per variant, e.g. [Set(["color"]), Set(["color","partNo"]), ...]
const duplicateFieldMap = computed(() => {
	const result = variants.value.map(() => new Set());

	uniqueFields.forEach((field) => {
		const seen = {};

		variants.value.forEach((v, i) => {
			const key = dupKey(v, field);
			if (key === null) return;

			if (key in seen) {
				result[i].add(field);
				result[seen[key]].add(field);
			} else {
				seen[key] = i;
			}
		});
	});

	return result;
});

const isDup = (index, field) => !!duplicateFieldMap.value[index]?.has(field);
const variantHasDuplicate = (index) => (duplicateFieldMap.value[index]?.size || 0) > 0;

const hasEmptyVariant = computed(() => variants.value.some(isVariantEmpty));
const hasDuplicateVariant = computed(() =>
	duplicateFieldMap.value.some(s => s.size > 0)
);

/* ------------------- IMAGES ------------------- */
const handleFileUpload = (e, variant, imgIndex) => {
	const file = e.target.files[0];
	if (file) {
		variant.images[imgIndex].file = file;
		variant.images[imgIndex].url = URL.createObjectURL(file);
	}
};

const removeImage = (variant, imgIndex) => {
	variant.images[imgIndex].url = "";
	delete variant.images[imgIndex].file;
};

/* ------------------- SAVE GATING ------------------- */
const canSave = computed(() =>
	hasItemDescription.value &&
	!!selectedSubCategory.value &&
	!descriptionExists.value &&
	!checkingDescription.value &&
	variants.value.length > 0 &&
	!hasEmptyVariant.value &&
	!hasDuplicateVariant.value &&
	!isSaving.value
);

/* ------------------- SAVE ITEM ------------------- */
const saveItem = async () => {
	if (!canSave.value) return;

	try {
		isSaving.value = true;

		const formData = new FormData();
		formData.append("item_code", itemCode.value);
		formData.append("sub_category_id", selectedSubCategory.value.id);
		formData.append("item_description", itemDescription.value.trim());

		variants.value.forEach((variant, vIndex) => {
			formData.append(`variants[${vIndex}][variant_item_code]`, variant.variant_item_code);
			formData.append(`variants[${vIndex}][partNo]`, variant.partNo);
			formData.append(`variants[${vIndex}][partNoSemt]`, variant.partNoSemt);
			formData.append(`variants[${vIndex}][partNoNkk]`, variant.partNoNkk);
			formData.append(`variants[${vIndex}][partNoNiigata]`, variant.partNoNiigata);
			formData.append(`variants[${vIndex}][type]`, variant.type);
			formData.append(`variants[${vIndex}][model]`, variant.model);
			formData.append(`variants[${vIndex}][size]`, variant.size);
			formData.append(`variants[${vIndex}][color]`, variant.color);
			formData.append(`variants[${vIndex}][material]`, variant.material);
			formData.append(`variants[${vIndex}][rating]`, variant.rating);
			formData.append(`variants[${vIndex}][otherSpecs]`, variant.otherSpecs);

			variant.images.forEach((img, imgIndex) => {
				if (img.file) {
					formData.append(`variants[${vIndex}][images][${imgIndex}]`, img.file);
				}
			});
		});

		const res = await axios.post("/api/items", formData, {
			headers: { "Content-Type": "multipart/form-data" }
		});

		if (res.data.status === "success") {
			// non-admin: tell them it is waiting for approval
			if (!isAdmin.value) alert(res.data.message);
			window.location.href = `/masterfile/items/edit/${res.data.item_id}`;
		}
	} catch (error) {
		console.error(error);
		alert(error.response?.data?.message || "Failed to save item");
	} finally {
		isSaving.value = false;
	}
};
</script>

<template>
	<navigation>
		<pageCard v-if="isAuthorized">
			<!-- HEADER -->
			<div class="flex items-center justify-between mb-6">
				<div>
					<h2 class="text-2xl font-bold text-gray-800">Add Item</h2>
					<p class="text-sm text-gray-500">Create item and manage its variants</p>
				</div>

				<button @click="goBack"
					class="flex items-center px-4 py-2 text-sm border rounded-lg hover:bg-gray-100 transition">
					← Back to List
				</button>
			</div>

			<!-- approval notice (non-admin only) -->
			<div v-if="!isAdmin"
				class="mb-6 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">
				This item will be saved as <strong>pending</strong> and needs an admin's approval before it is final.
			</div>

			<!-- ================= ITEM INFO ================= -->
			<div class="bg-gray-50 border rounded-xl p-5 mb-6">
				<h3 class="font-semibold text-gray-700 mb-4">Item Information</h3>

				<div class="grid md:grid-cols-3 gap-4">
					<!-- Item Code -->
					<div>
						<label class="form-label">Item Code</label>
						<input type="text" :value="itemCode" readonly class="form-input bg-gray-100 font-semibold" />
					</div>

					<!-- Sub Category (searchable) -->
					<div class="relative">
						<label :class="['form-label', subCategoryError ? '!text-red-600' : '']">
							Sub Category <span class="text-red-500">*</span>
						</label>
						<input
							v-model="subCategorySearch"
							@focus="openSubCategoryDropdown"
							@click="openSubCategoryDropdown"
							@input="openSubCategoryDropdown"
							@blur="showSubCategoryDropdown = false"
							placeholder="Search sub category..."
							autocomplete="off"
							:class="['form-input', subCategoryError ? '!border-red-500 !bg-red-50 ring-1 ring-red-300' : '']" />
						<p v-if="subCategoryError" class="text-xs text-red-600 mt-1">
							Sub category is required. Select one from the list.
						</p>

						<div v-if="showSubCategoryDropdown"
							class="absolute z-20 mt-1 w-full bg-white border rounded-lg shadow-lg max-h-56 overflow-y-auto">

							<div v-if="filteredSubCategories.length === 0" class="px-3 py-2 text-sm text-gray-400">
								No matches found.
							</div>

							<div v-for="sub in filteredSubCategories" :key="sub.id"
								@mousedown.prevent="selectSubCategory(sub)"
								class="px-3 py-2 text-sm cursor-pointer hover:bg-blue-50 text-gray-800">
								{{ sub.sub_cat_name }}
							</div>
						</div>
					</div>

					<!-- Category -->
					<div>
						<label class="form-label">Category</label>
						<input :value="categoryName" readonly class="form-input bg-gray-100" />
					</div>
				</div>

				<!-- Description -->
				<div class="mt-4">
					<label :class="['form-label', (descriptionError || descriptionExists) ? '!text-red-600' : '']">
						Item Description <span class="text-red-500">*</span>
					</label>
					<input v-model="itemDescription" placeholder="Enter item description..."
						:class="['form-input', (descriptionError || descriptionExists) ? '!border-red-500 !bg-red-50 ring-1 ring-red-300' : '']" />
					<p v-if="descriptionError" class="text-xs text-red-600 mt-1">
						Item description is required.
					</p>
					<p v-else-if="checkingDescription" class="text-xs text-gray-400 mt-1">Checking...</p>
					<p v-else-if="descriptionExists" class="text-xs text-red-600 mt-1">
						This item description already exists.
					</p>
				</div>
			</div>

			<!-- ================= VARIANTS ================= -->
			<div class="flex justify-between items-center mb-3">
				<h3 class="text-lg font-semibold text-gray-800">
					Variants <span class="text-red-500">*</span>
					<span class="text-xs font-normal text-gray-500 ml-1">
						({{ variants.length }} added, at least 1 required)
					</span>
				</h3>

				<div class="flex items-center gap-2">
					<button v-if="variants.length > 1" @click="toggleAll"
						class="px-3 py-2 text-sm border rounded-lg hover:bg-gray-100 transition">
						{{ allExpanded ? 'Collapse all' : 'Expand all' }}
					</button>

					<button @click="addVariant" :disabled="!canAddVariant"
						class="btn-primary disabled:opacity-50 disabled:cursor-not-allowed">
						<PlusIcon class="w-4 h-4 mr-1" />
						Add Variant
					</button>
				</div>
			</div>

			<p v-if="!canAddVariant && !hasVariants" class="text-xs text-gray-400 mb-3">
				Select a sub category and enter an item description before adding variants.
			</p>

			<div v-if="canAddVariant && variants.length === 0"
				class="text-sm text-gray-500 border border-dashed rounded-xl p-6 text-center">
				No variants yet. Click <strong>Add Variant</strong> to add at least one.
			</div>

			<!-- Variant Cards -->
			<div class="space-y-3">
				<div v-for="(variant, index) in variants" :key="variant.uid" :id="`variant-${variant.uid}`"
					:class="['bg-white border border-l-4 border-l-blue-600 rounded-xl shadow-sm overflow-hidden',
						variantHasDuplicate(index) ? 'ring-2 ring-red-300' : '']">

					<!-- Header (click to expand/collapse) -->
					<div @click="toggleVariant(variant)"
						class="flex items-center gap-3 px-4 py-3 cursor-pointer select-none transition bg-blue-50 hover:bg-blue-100">

						<ChevronDownIcon
							:class="['w-4 h-4 shrink-0 text-blue-700 transition-transform', variant.expanded ? 'rotate-180' : '']" />

						<span
							class="w-7 h-7 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center shrink-0">
							{{ index + 1 }}
						</span>

						<span
							class="text-xs border border-blue-200 bg-white text-blue-700 rounded px-2 py-0.5 font-medium shrink-0">
							{{ variant.variant_item_code }}
						</span>

						<div class="ml-auto flex items-center gap-2 shrink-0">
							<span v-if="variantHasDuplicate(index)"
								class="text-xs bg-red-100 text-red-700 rounded px-2 py-0.5">Duplicate</span>

							<button @click.stop="deleteVariant(index)"
								class="text-red-600 hover:bg-red-100 p-1.5 rounded">
								<XMarkIcon class="w-5 h-5" />
							</button>
						</div>
					</div>

					<!-- Body -->
					<div v-if="variant.expanded" class="p-4 space-y-4">
						<p v-if="isVariantEmpty(variant)" class="text-xs text-amber-600">
							Fill in at least one field to save this variant.
						</p>

						<div class="grid grid-cols-2 md:grid-cols-4 gap-3">
							<div v-for="f in fieldDefs" :key="f.key" :class="f.span">
								<label :class="['form-label', isDup(index, f.key) ? '!text-red-600' : '']">
									{{ f.label }}
								</label>
								<input v-model="variant[f.key]"
									:class="['form-input', isDup(index, f.key) ? '!border-red-500 !bg-red-50 ring-1 ring-red-300' : '']" />
								<p v-if="isDup(index, f.key)" class="text-xs text-red-600 mt-1">
									{{ dupMessage(f.key) }}
								</p>
							</div>
						</div>

						<!-- Other specs + images side by side -->
						<div class="grid md:grid-cols-2 gap-4">
							<div>
								<label :class="['form-label', isDup(index, 'otherSpecs') ? '!text-red-600' : '']">
									Other Specs
								</label>
								<textarea v-model="variant.otherSpecs" rows="4"
									:class="['form-input', isDup(index, 'otherSpecs') ? '!border-red-500 !bg-red-50 ring-1 ring-red-300' : '']"></textarea>
								<p v-if="isDup(index, 'otherSpecs')" class="text-xs text-red-600 mt-1">
									{{ dupMessage('otherSpecs') }}
								</p>
							</div>

							<div>
								<label class="form-label mb-1 block">Images</label>
								<div class="grid grid-cols-3 gap-2">
									<div v-for="(image, imgIndex) in variant.images" :key="imgIndex"
										class="upload-tile !h-24">
										<img v-if="image.url" :src="image.url" class="upload-img" />
										<span v-else class="text-gray-400 text-xs text-center px-1">
											Image {{ imgIndex + 1 }}
										</span>

										<input type="file" accept="image/*"
											class="absolute inset-0 opacity-0 cursor-pointer"
											@change="handleFileUpload($event, variant, imgIndex)" />

										<button v-if="image.url" @click.stop="removeImage(variant, imgIndex)"
											class="upload-remove">✕</button>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- ================= SAVE BAR ================= -->
			<div class="sticky bottom-0 bg-white border-t mt-8 pt-4 flex justify-end">
				<button @click="saveItem" :disabled="!canSave"
					class="btn-success disabled:opacity-50 disabled:cursor-not-allowed">
					{{ isSaving ? 'Saving...' : (isAdmin ? 'Save Item' : 'Submit for Approval') }}
				</button>
			</div>
		</pageCard>

		<!-- shown while the access check runs -->
		<div v-else class="py-20 text-center text-gray-400">
			Checking access...
		</div>
	</navigation>
</template>