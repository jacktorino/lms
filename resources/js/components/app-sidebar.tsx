import { Link, usePage } from "@inertiajs/react";
import {
    BookOpen,
    BookPlus,
    ClipboardList,
    LayoutGrid,
    FileText,
    ChartNoAxesColumnIncreasing,
    UsersRound,
    Settings2,
} from "lucide-react";
import { NavMain } from "@/components/nav-main";
import { NavUser } from "@/components/nav-user";
import AppLogo from "@/components/app-logo";
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarTrigger,
} from "@/components/ui/sidebar";
import type { NavSection } from "@/types";

const learnerSections: NavSection[] = [
    {
        label: "Monitor",
        items: [
            { title: "Overview", href: "/", icon: LayoutGrid },
            { title: "Course catalogue", href: "/courses", icon: BookOpen },
        ],
    },
    {
        label: "Learning",
        items: [
            {
                title: "My progress",
                href: "/progress",
                icon: ChartNoAxesColumnIncreasing,
            },
            { title: "Study materials", href: "/my-materials", icon: FileText },
        ],
    },
];

const adminSections: NavSection[] = [
    {
        label: "Monitor",
        items: [
            { title: "Dashboard", href: "/admin/dashboard", icon: LayoutGrid },
            {
                title: "Course catalogue",
                href: "/admin/catalog",
                icon: BookOpen,
            },
        ],
    },
    {
        label: "Teaching",
        items: [
            { title: "Manage courses", href: "/admin/catalog", icon: BookPlus },
        ],
    },
    {
        label: "Administration",
        items: [
            { title: "User accounts", href: "/admin/users", icon: UsersRound },
            {
                title: "Manage enrollments",
                href: "/admin/enrollments",
                icon: ClipboardList,
            },
            { title: "Settings", href: "/settings/profile", icon: Settings2 },
        ],
    },
];

export function AppSidebar() {
    const { auth } = usePage().props;
    const isAdmin = auth.user?.role === "admin";
    const navSections = isAdmin
        ? adminSections
        : auth.user
          ? learnerSections
          : learnerSections.slice(0, 1);

    return (
        <Sidebar collapsible="icon" variant="floating" className="p-3">
            <SidebarHeader className="p-2 group-data-[collapsible=icon]:items-center group-data-[collapsible=icon]:px-0">
                <Link
                    prefetch
                    className="flex items-center gap-2.5 rounded-lg p-1.5 transition-colors group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:p-0"
                >
                    {/* Fixed square wrapper so the circular seal never clips */}
                    <div className="flex size-10 shrink-0 items-center justify-center">
                        <img
                            src="/images/uv-logo.png"
                            alt="Logo"
                            className="size-10 object-contain"
                        />
                    </div>

                    {/* Hide title cleanly when collapsed */}
                    <div className="grid flex-1 text-left leading-tight group-data-[collapsible=icon]:hidden">
                        <small>University of the Visayas</small>
                        <span className="truncate text-base font-bold">
                            Lifelong Learning
                        </span>
                    </div>
                </Link>
            </SidebarHeader>

            <SidebarContent className="group-data-[collapsible=icon]:items-center">
                <NavMain sections={navSections} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
