<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    LayoutGrid,
    Package,
    ClipboardList,
    ReceiptText,
    UserPlus,
    UsersRound,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

const page = usePage();
const mainNavItems = computed<NavItem[]>(() => {
    const storeId = page.url.match(/^\/stores\/(\d+)(?:\/|$)/)?.[1];

    return [
        {
            title: 'Tableau de bord',
            href: storeId ? `/stores/${storeId}` : dashboard(),
            icon: LayoutGrid,
        },
        ...(storeId
            ? [
                  {
                      title: 'Produits & stocks',
                      href: `/stores/${storeId}/products`,
                      icon: Package,
                  },
                  {
                      title: 'Ventes',
                      href: `/stores/${storeId}/sales`,
                      icon: ReceiptText,
                  },
                  {
                      title: 'Commandes',
                      href: `/stores/${storeId}/orders`,
                      icon: ClipboardList,
                  },
                  {
                      title: 'Clients',
                      href: `/stores/${storeId}/customers`,
                      icon: UsersRound,
                  },
                  {
                      title: 'Équipe',
                      href: `/stores/${storeId}/team`,
                      icon: UserPlus,
                  },
              ]
            : []),
    ];
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
