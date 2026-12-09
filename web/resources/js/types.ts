export type Flash = {
    success?: string | null;
    error?: string | null;
};

export type SharedProps = {
    flash: Flash;
};
