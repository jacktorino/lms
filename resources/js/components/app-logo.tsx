import { usePage } from "@inertiajs/react";

export default function AppLogo() {
    const { name } = usePage().props;

    return (
        <>
            <div className="flex aspect-square size-11 shrink-0 items-center justify-center overflow-hidden rounded-full bg-white">
                <img
                    src="/images/uv-logo.png"
                    alt="University of the Visayas"
                    className="size-full object-contain"
                />
            </div>
            <div className="ml-1 grid flex-1 text-left text-lg">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    {name === "Laravel" ? "Lifelong Learning" : name}
                </span>
            </div>
        </>
    );
}
