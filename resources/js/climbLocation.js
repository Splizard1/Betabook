const holdColours = new Map([
    ["black", "#29282b"],
    ["blue", "#3675cb"],
    ["brown", "#875841"],
    ["green", "#3a874d"],
    ["grey", "#777c85"],
    ["gray", "#777c85"],
    ["orange", "#e4782f"],
    ["pink", "#e378a2"],
    ["purple", "#8954ad"],
    ["red", "#d74c47"],
    ["teal", "#249789"],
    ["white", "#fff"],
    ["yellow", "#e8bb36"],
]);

export function climbLabel(climb) {
    return [climb?.grade, climb?.colour].filter(Boolean).join(" ") || "Climb";
}

export function climbHoldColour(climb) {
    return holdColours.get(climb?.colour?.trim().toLowerCase()) ?? null;
}

export function climbLocationLabel(climb) {
    return climb?.layout_location?.level ?? "";
}

export function climbPinArea(climb) {
    const { x, y } = climb?.layout_position ?? {};
    if (!Number.isFinite(x) || !Number.isFinite(y)) return "";

    // Positions are percentages measured from the top-left corner of the floor plan.
    const row = y < 100 / 3 ? "top" : y > 200 / 3 ? "bottom" : "";
    const column = x < 100 / 3 ? "left" : x > 200 / 3 ? "right" : "centre";
    return [row, column].filter(Boolean).join(" ");
}

export function climbLayoutHref(climb) {
    const gymId = climb?.gym_id ?? climb?.gym?.id;
    if (!gymId || !climb.layout_location || climb.retired_at) return null;

    return `/gyms/${gymId}?climb=${climb.id}#gym-layout`;
}
