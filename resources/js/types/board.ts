/** A whiteboard's content; same shape on the server (App\Support\BoardContent). */
export type BoardContent = {
    title: string;
    columns: string[];
    rows: string[][];
    /** Same shape as rows: a category id coloring the cell, or null. */
    marks: (number | null)[][];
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

export type BoardCategory = {
    id: number;
    name: string;
    color: string;
    is_active: boolean;
};

/** A cell in the editor; row -1 is the header row. */
export type CellRef = { row: number; col: number };
