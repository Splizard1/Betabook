export function climbLocationLabel(climb) {
    return climb?.layout_location?.level ?? "";
}

export function climbLayoutHref(climb) {
    const gymId = climb?.gym_id ?? climb?.gym?.id;
    if (!gymId || !climb.layout_location || climb.retired_at) return null;

    return `/gyms/${gymId}?climb=${climb.id}#gym-layout`;
}
