import { Link } from "@inertiajs/react";
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from "@/components/ui/sidebar";
import { useCurrentUrl } from "@/hooks/use-current-url";
import type { NavSection } from "@/types";

export function NavMain({ sections }: { sections: NavSection[] }) {
    const { isCurrentUrl } = useCurrentUrl();

    return (
        <div className="space-y-5 px-2 py-2 group-data-[collapsible=icon]:space-y-1 group-data-[collapsible=icon]:px-0 group-data-[collapsible=icon]:py-1.5">
            {sections.map((section) => (
                <SidebarGroup
                    key={section.label}
                    className="p-0 group-data-[collapsible=icon]:flex group-data-[collapsible=icon]:flex-col group-data-[collapsible=icon]:items-center group-data-[collapsible=icon]:gap-1"
                >
                    <SidebarGroupLabel className="h-7 px-2 text-[10px] font-bold tracking-[0.16em] text-muted-foreground uppercase group-data-[collapsible=icon]:hidden">
                        {section.label}
                    </SidebarGroupLabel>
                    <SidebarMenu className="gap-1 group-data-[collapsible=icon]:w-auto group-data-[collapsible=icon]:items-center">
                        {section.items.map((item) => (
                            <SidebarMenuItem
                                key={item.title}
                                className="group-data-[collapsible=icon]:flex group-data-[collapsible=icon]:justify-center"
                            >
                                <SidebarMenuButton
                                    asChild
                                    isActive={isCurrentUrl(item.href)}
                                    tooltip={{ children: item.title }}
                                    className="group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:p-0!"
                                >
                                    <Link
                                        href={item.href}
                                        prefetch
                                        className="group-data-[collapsible=icon]:flex group-data-[collapsible=icon]:items-center group-data-[collapsible=icon]:justify-center"
                                    >
                                        {item.icon && <item.icon />}
                                        <span className="group-data-[collapsible=icon]:hidden">
                                            {item.title}
                                        </span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        ))}
                    </SidebarMenu>
                </SidebarGroup>
            ))}
        </div>
    );
}
