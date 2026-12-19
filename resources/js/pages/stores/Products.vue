<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { dashboard } from '@/routes';

type Variant = {
    id: number;
    name: string;
    sku: string | null;
    price: string | number | null;
    stock_quantity: string | number;
    reorder_level: string | number;
};

type Product = {
    id: number;
    name: string;
    description: string | null;
    unit: string;
    is_active: boolean;
    image_url: string | null;
    variants: Variant[];
};

const props = defineProps<{
    store: {
        id: number;
        name: string;
        currency: string;
        logo_url: string | null;
        can_manage: boolean;
    };
    products: Product[];
}>();

const productForm = useForm({
    name: '',
    description: '',
    unit: 'pièce',
    tax_rate: null as number | null,
    image: null as File | null,
    variants: [
        {
            name: 'Standard',
            sku: '',
            price: 0,
            stock_quantity: 0,
            reorder_level: 0,
        },
    ],
});

const imageForm = useForm({ image: null as File | null });
const pendingImages = ref<Record<number, File | null>>({});
const selectedVariant = ref<Variant | null>(null);
const stockForm = useForm({
    direction: 'increase',
    quantity: 1,
    note: '',
});

const currencyFormatter = new Intl.NumberFormat('fr-FR', {
    style: 'currency',
    currency: props.store.currency,
});

function createProduct() {
    productForm.post(`/stores/${props.store.id}/products`, {
        forceFormData: true,
        onSuccess: () => productForm.reset(),
    });
}

function setProductImage(event: Event) {
    const input = event.target as HTMLInputElement;
    productForm.image = input.files?.[0] ?? null;
}

function selectReplacementImage(productId: number, event: Event) {
    const input = event.target as HTMLInputElement;
    pendingImages.value[productId] = input.files?.[0] ?? null;
}

function updateProductImage(product: Product) {
    const image = pendingImages.value[product.id];
    if (!image) {
        return;
    }

    imageForm.image = image;
    imageForm.post(`/stores/${props.store.id}/products/${product.id}/image`, {
        forceFormData: true,
        onSuccess: () => {
            delete pendingImages.value[product.id];
            imageForm.reset();
        },
    });
}

function removeProductImage(product: Product) {
    router.delete(`/stores/${props.store.id}/products/${product.id}/image`);
}

function addVariant() {
    productForm.variants.push({
        name: `Variante ${productForm.variants.length + 1}`,
        sku: '',
        price: 0,
        stock_quantity: 0,
        reorder_level: 0,
    });
}

function removeVariant(index: number) {
    if (productForm.variants.length > 1) {
        productForm.variants.splice(index, 1);
    }
}

function adjustStock(variant: Variant) {
    selectedVariant.value = variant;
    stockForm.reset();
    stockForm.clearErrors();
}

function submitStockAdjustment() {
    if (!selectedVariant.value) {
        return;
    }

    stockForm.patch(
        `/stores/${props.store.id}/variants/${selectedVariant.value.id}/stock`,
        {
            onSuccess: () => {
                selectedVariant.value = null;
                stockForm.reset();
            },
        },
    );
}

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Produits', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="`Produits — ${store.name}`" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <div
            class="flex flex-col justify-between gap-3 sm:flex-row sm:items-end"
        >
            <div>
                <div class="flex items-center gap-2">
                    <img
                        v-if="store.logo_url"
                        :src="store.logo_url"
                        :alt="`Logo de ${store.name}`"
                        class="size-8 rounded-md border object-cover"
                    />
                    <Link
                        :href="`/stores/${store.id}`"
                        class="text-sm font-medium text-muted-foreground hover:text-foreground"
                    >
                        {{ store.name }}
                    </Link>
                </div>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                    Catalogue produits
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Gérez vos références, prix et niveaux de stock.
                </p>
            </div>
            <Link
                :href="`/stores/${store.id}`"
                class="text-sm font-medium text-primary hover:underline"
                >Retour au tableau de bord</Link
            >
        </div>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
            <section class="rounded-xl border bg-card">
                <div
                    class="flex items-center justify-between border-b px-5 py-4"
                >
                    <h2 class="font-semibold">Produits</h2>
                    <span class="text-sm text-muted-foreground"
                        >{{ products.length }} référence(s)</span
                    >
                </div>

                <div v-if="products.length" class="divide-y">
                    <article
                        v-for="product in products"
                        :key="product.id"
                        class="p-5"
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-3"
                        >
                            <div class="flex items-start gap-3">
                                <img
                                    v-if="product.image_url"
                                    :src="product.image_url"
                                    :alt="`Image de ${product.name}`"
                                    class="size-16 rounded-lg border object-cover"
                                    loading="lazy"
                                />
                                <h3 class="font-medium">{{ product.name }}</h3>
                            </div>
                            <span
                                class="rounded-full bg-muted px-2.5 py-1 text-xs text-muted-foreground"
                                >{{ product.unit }}</span
                            >
                        </div>

                        <div
                            v-if="store.can_manage"
                            class="mt-3 flex flex-wrap items-end gap-3"
                        >
                            <div>
                                <label
                                    :for="`product-image-${product.id}`"
                                    class="mb-1.5 block text-xs font-medium"
                                    >{{
                                        product.image_url
                                            ? 'Remplacer l’image'
                                            : 'Ajouter une image'
                                    }}</label
                                >
                                <input
                                    :id="`product-image-${product.id}`"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    class="block max-w-64 text-xs file:mr-2 file:rounded-md file:border-0 file:bg-muted file:px-2 file:py-1.5"
                                    @change="
                                        selectReplacementImage(
                                            product.id,
                                            $event,
                                        )
                                    "
                                />
                                <p
                                    v-if="imageForm.errors.image"
                                    class="mt-1 text-xs text-destructive"
                                >
                                    {{ imageForm.errors.image }}
                                </p>
                            </div>
                            <button
                                v-if="pendingImages[product.id]"
                                type="button"
                                :disabled="imageForm.processing"
                                class="rounded-lg bg-primary px-3 py-2 text-xs font-medium text-primary-foreground disabled:opacity-60"
                                @click="updateProductImage(product)"
                            >
                                Enregistrer l’image
                            </button>
                            <button
                                v-if="product.image_url"
                                type="button"
                                class="rounded-lg border px-3 py-2 text-xs font-medium text-destructive"
                                @click="removeProductImage(product)"
                            >
                                Supprimer l’image
                            </button>
                        </div>

                        <p
                            v-if="product.description"
                            class="mt-1 text-sm text-muted-foreground"
                        >
                            {{ product.description }}
                        </p>

                        <div
                            v-for="variant in product.variants"
                            :key="variant.id"
                            class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-muted/40 px-3 py-3"
                        >
                            <div
                                class="grid flex-1 grid-cols-2 gap-3 sm:grid-cols-3"
                            >
                                <div>
                                    <p class="text-xs text-muted-foreground">
                                        Variante
                                    </p>
                                    <p class="mt-1 text-sm font-medium">
                                        {{ variant.name }}
                                    </p>
                                </div>
                                <div>
                                    <p class="text-xs text-muted-foreground">
                                        Prix
                                    </p>
                                    <p class="mt-1 text-sm font-medium">
                                        {{
                                            currencyFormatter.format(
                                                Number(variant.price ?? 0),
                                            )
                                        }}
                                    </p>
                                </div>
                                <div>
                                    <p class="text-xs text-muted-foreground">
                                        Stock
                                    </p>
                                    <p
                                        class="mt-1 text-sm font-medium"
                                        :class="
                                            Number(variant.stock_quantity) <=
                                            Number(variant.reorder_level)
                                                ? 'text-amber-700'
                                                : ''
                                        "
                                    >
                                        {{ variant.stock_quantity }}
                                        {{ product.unit }}
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                class="rounded-lg border bg-background px-3 py-2 text-xs font-medium transition hover:bg-muted"
                                @click="adjustStock(variant)"
                            >
                                Ajuster le stock
                            </button>
                        </div>
                    </article>
                </div>

                <div v-else class="px-5 py-12 text-center">
                    <p class="font-medium">Votre catalogue est vide</p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Ajoutez votre premier produit avec son prix et son stock
                        initial.
                    </p>
                </div>
            </section>

            <section class="rounded-xl border bg-card p-5">
                <h2 class="font-semibold">Ajouter un produit</h2>
                <form class="mt-5 grid gap-4" @submit.prevent="createProduct">
                    <p
                        v-if="
                            productForm.errors[
                                'subscription' as keyof typeof productForm.errors
                            ]
                        "
                        class="rounded-lg bg-amber-500/10 p-3 text-sm text-amber-800"
                    >
                        {{
                            productForm.errors[
                                'subscription' as keyof typeof productForm.errors
                            ]
                        }}
                        <Link
                            :href="`/stores/${store.id}/subscription`"
                            class="ml-1 font-semibold underline"
                        >
                            Voir l’abonnement
                        </Link>
                    </p>
                    <div>
                        <label
                            for="product-name"
                            class="mb-1.5 block text-sm font-medium"
                            >Nom</label
                        >
                        <input
                            id="product-name"
                            v-model="productForm.name"
                            required
                            maxlength="255"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                        />
                        <p
                            v-if="productForm.errors.name"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ productForm.errors.name }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="product-description"
                            class="mb-1.5 block text-sm font-medium"
                            >Description</label
                        >
                        <textarea
                            id="product-description"
                            v-model="productForm.description"
                            rows="2"
                            maxlength="5000"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                        ></textarea>
                    </div>
                    <div>
                        <div>
                            <label
                                for="product-unit"
                                class="mb-1.5 block text-sm font-medium"
                                >Unité</label
                            >
                            <input
                                id="product-unit"
                                v-model="productForm.unit"
                                required
                                maxlength="24"
                                class="w-full rounded-lg border bg-background px-3 py-2 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                                placeholder="unité, kg, litre…"
                            />
                        </div>
                    </div>
                    <div>
                        <label
                            for="product-image"
                            class="mb-1.5 block text-sm font-medium"
                            >Image du produit (facultative, JPG/PNG/WebP, 5 Mo
                            max.)</label
                        >
                        <input
                            id="product-image"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="block w-full text-sm file:mr-3 file:rounded-md file:border-0 file:bg-muted file:px-3 file:py-2"
                            @change="setProductImage"
                        />
                        <p
                            v-if="productForm.errors.image"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ productForm.errors.image }}
                        </p>
                    </div>
                    <div>
                        <div class="mb-2 flex items-center justify-between">
                            <h3 class="text-sm font-medium">
                                Variantes et stock
                            </h3>
                            <button
                                type="button"
                                class="text-xs font-medium text-primary hover:underline"
                                @click="addVariant"
                            >
                                Ajouter une variante
                            </button>
                        </div>
                        <div class="grid gap-3">
                            <fieldset
                                v-for="(variant, index) in productForm.variants"
                                :key="index"
                                class="grid gap-3 rounded-lg border p-3"
                            >
                                <div class="flex items-center justify-between">
                                    <legend
                                        class="text-xs font-medium text-muted-foreground"
                                    >
                                        Variante {{ index + 1 }}
                                    </legend>
                                    <button
                                        v-if="productForm.variants.length > 1"
                                        type="button"
                                        class="text-xs text-muted-foreground hover:text-destructive"
                                        @click="removeVariant(index)"
                                    >
                                        Supprimer
                                    </button>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label
                                            :for="`variant-${index}-name`"
                                            class="mb-1.5 block text-xs font-medium"
                                            >Nom / option</label
                                        >
                                        <input
                                            :id="`variant-${index}-name`"
                                            v-model="variant.name"
                                            required
                                            maxlength="255"
                                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                                            placeholder="Standard, Rouge / M…"
                                        />
                                        <p
                                            v-if="
                                                productForm.errors[
                                                    `variants.${index}.name`
                                                ]
                                            "
                                            class="mt-1 text-xs text-destructive"
                                        >
                                            {{
                                                productForm.errors[
                                                    `variants.${index}.name`
                                                ]
                                            }}
                                        </p>
                                    </div>
                                    <div>
                                        <label
                                            :for="`variant-${index}-sku`"
                                            class="mb-1.5 block text-xs font-medium"
                                            >SKU</label
                                        >
                                        <input
                                            :id="`variant-${index}-sku`"
                                            v-model="variant.sku"
                                            maxlength="255"
                                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                                        />
                                        <p
                                            v-if="
                                                productForm.errors[
                                                    `variants.${index}.sku`
                                                ]
                                            "
                                            class="mt-1 text-xs text-destructive"
                                        >
                                            {{
                                                productForm.errors[
                                                    `variants.${index}.sku`
                                                ]
                                            }}
                                        </p>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label
                                            :for="`variant-${index}-price`"
                                            class="mb-1.5 block text-xs font-medium"
                                            >Prix ({{ store.currency }})</label
                                        >
                                        <input
                                            :id="`variant-${index}-price`"
                                            v-model.number="variant.price"
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            required
                                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                                        />
                                        <p
                                            v-if="
                                                productForm.errors[
                                                    `variants.${index}.price`
                                                ]
                                            "
                                            class="mt-1 text-xs text-destructive"
                                        >
                                            {{
                                                productForm.errors[
                                                    `variants.${index}.price`
                                                ]
                                            }}
                                        </p>
                                    </div>
                                    <div>
                                        <label
                                            :for="`variant-${index}-stock`"
                                            class="mb-1.5 block text-xs font-medium"
                                            >Stock initial</label
                                        >
                                        <input
                                            :id="`variant-${index}-stock`"
                                            v-model.number="
                                                variant.stock_quantity
                                            "
                                            type="number"
                                            min="0"
                                            step="0.001"
                                            required
                                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                                        />
                                        <p
                                            v-if="
                                                productForm.errors[
                                                    `variants.${index}.stock_quantity`
                                                ]
                                            "
                                            class="mt-1 text-xs text-destructive"
                                        >
                                            {{
                                                productForm.errors[
                                                    `variants.${index}.stock_quantity`
                                                ]
                                            }}
                                        </p>
                                    </div>
                                </div>
                                <div>
                                    <label
                                        :for="`variant-${index}-reorder`"
                                        class="mb-1.5 block text-xs font-medium"
                                        >Seuil bas</label
                                    >
                                    <input
                                        :id="`variant-${index}-reorder`"
                                        v-model.number="variant.reorder_level"
                                        type="number"
                                        min="0"
                                        step="0.001"
                                        required
                                        class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                                    />
                                    <p
                                        v-if="
                                            productForm.errors[
                                                `variants.${index}.reorder_level`
                                            ]
                                        "
                                        class="mt-1 text-xs text-destructive"
                                    >
                                        {{
                                            productForm.errors[
                                                `variants.${index}.reorder_level`
                                            ]
                                        }}
                                    </p>
                                </div>
                            </fieldset>
                        </div>
                    </div>
                    <div>
                        <label
                            for="product-tax"
                            class="mb-1.5 block text-sm font-medium"
                            >Taxe (%)</label
                        >
                        <input
                            id="product-tax"
                            v-model.number="productForm.tax_rate"
                            type="number"
                            min="0"
                            max="100"
                            step="0.01"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/20"
                            placeholder="Par défaut boutique"
                        />
                    </div>
                    <p
                        v-if="
                            productForm.errors.tax_rate ||
                            productForm.errors.unit ||
                            productForm.errors.variants
                        "
                        class="text-xs text-destructive"
                    >
                        {{
                            productForm.errors.tax_rate ||
                            productForm.errors.unit ||
                            productForm.errors.variants
                        }}
                    </p>
                    <button
                        type="submit"
                        :disabled="productForm.processing"
                        class="rounded-lg bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground transition hover:opacity-90 disabled:opacity-60"
                    >
                        {{
                            productForm.processing
                                ? 'Ajout…'
                                : 'Ajouter au catalogue'
                        }}
                    </button>
                </form>
            </section>
        </div>

        <div
            v-if="selectedVariant"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            @click.self="selectedVariant = null"
        >
            <section
                class="w-full max-w-md rounded-xl border bg-background p-6 shadow-xl"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold">Ajuster le stock</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ selectedVariant.name }} · stock actuel :
                            {{ selectedVariant.stock_quantity }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="text-sm text-muted-foreground hover:text-foreground"
                        aria-label="Fermer"
                        @click="selectedVariant = null"
                    >
                        ✕
                    </button>
                </div>
                <form
                    class="mt-5 grid gap-4"
                    @submit.prevent="submitStockAdjustment"
                >
                    <div>
                        <label
                            for="stock-direction"
                            class="mb-1.5 block text-sm font-medium"
                            >Mouvement</label
                        >
                        <select
                            id="stock-direction"
                            v-model="stockForm.direction"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        >
                            <option value="increase">Ajouter au stock</option>
                            <option value="decrease">Retirer du stock</option>
                        </select>
                    </div>
                    <div>
                        <label
                            for="stock-quantity"
                            class="mb-1.5 block text-sm font-medium"
                            >Quantité</label
                        >
                        <input
                            id="stock-quantity"
                            v-model.number="stockForm.quantity"
                            type="number"
                            min="0.001"
                            step="0.001"
                            required
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        />
                        <p
                            v-if="stockForm.errors.quantity"
                            class="mt-1 text-xs text-destructive"
                        >
                            {{ stockForm.errors.quantity }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="stock-note"
                            class="mb-1.5 block text-sm font-medium"
                            >Note (facultative)</label
                        >
                        <input
                            id="stock-note"
                            v-model="stockForm.note"
                            maxlength="1000"
                            class="w-full rounded-lg border bg-background px-3 py-2 text-sm"
                        />
                    </div>
                    <button
                        type="submit"
                        :disabled="stockForm.processing"
                        class="rounded-lg bg-primary px-4 py-2.5 text-sm font-medium text-primary-foreground disabled:opacity-60"
                    >
                        {{
                            stockForm.processing
                                ? 'Mise à jour…'
                                : 'Confirmer le mouvement'
                        }}
                    </button>
                </form>
            </section>
        </div>
    </div>
</template>
