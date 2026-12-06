/** An amount of money: rounded for reading, and the exact nine-decimal value. */
export type Money = {
    display: string;
    exact: string;
};

export type GenerationStatus = 'queued' | 'processing' | 'succeeded' | 'failed';

export type Generation = {
    id: string;
    pixelforge_id: string | null;
    status: GenerationStatus;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
    notice: string | null;
    error_code: string | null;
    error_message: string | null;
    estimate: { typical: Money; max: Money };
    cost: Money | null;
    usage: Record<string, number> | null;
    image_url: string | null;
    image_expired: boolean;
    created_at: string;
    completed_at: string | null;
};

export type Estimate = {
    typical: Money;
    max: Money;
    tokens: {
        input_text: { typical: number; max: number };
        input_image: number;
        output: number;
        reasoning: { min: number; max: number };
    };
    rates: Record<string, string>;
    markup_percent: number;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
};
