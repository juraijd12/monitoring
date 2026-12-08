/** A whiteboard's content; same shape on the server (App\Support\BoardContent). */
export type BoardContent = {
    title: string;
    columns: string[];
    rows: string[][];
    notice: string;
};

export type BoardTemplate = {
    key: string;
    /** Set for templates an administrator saved; null for built-in ones. */
    id: number | null;
    name: string;
    content: BoardContent;
};

export const MAX_COLUMNS = 12;
export const MAX_ROWS = 31;
