export interface ExamRow {
    id: number;
    title: string;
    level: string;
    duration_minutes: number;
    passing_score: number | string;
    is_published: boolean;
    attempts_count: number;
    board_exam: {
        id: number;
        name: string;
    };
    subjects: {
        id: number;
        name: string;
        pivot: {
            question_count: number;
        };
    }[];
}

export interface ExamSubjectOption {
    id: number;
    name: string;
    published: number;
}

export interface BoardExamOption {
    id: number;
    name: string;
    subjects: ExamSubjectOption[];
}

export interface ExamDetail {
    id: number;
    board_exam_id: number;
    title: string;
    level: string;
    duration_minutes: number;
    passing_score: number | string;
    is_published: boolean;
    subjects: {
        subject_id: number;
        question_count: number;
    }[];
}
