export type LeadStatus =
    | 'new'
    | 'contacted'
    | 'conversation'
    | 'meeting'
    | 'proposal'
    | 'won'
    | 'lost';

export type LostReason = 'no_reply' | 'opt_out';

export type Lead = {
    id: number;
    company_name: string;
    category: string | null;
    phone: string | null;
    whatsapp_phone: string | null;
    email: string | null;
    website: string | null;
    instagram: string | null;
    facebook: string | null;
    has_website: boolean;
    has_instagram: boolean;
    city: string | null;
    state: string | null;
    status: LeadStatus;
    /** Only sent by the screens that move Leads through the pipeline. */
    has_active_cadence?: boolean;
    lost_reason: LostReason | null;
    type: string | null;
    score: number | null;
    rating: string | null;
    reviews_count: number | null;
    source: string | null;
    google_maps_url: string | null;
    source_created_at: string | null;
    notes: string | null;
    summary: string | null;
    created_at: string;
    updated_at: string;
    /** Only sent with the Lead list; the board loads them per card. */
    message_templates?: RenderedMessageTemplate[];
};

export type LeadSortColumn = 'company_name' | 'score' | 'status';

export type LeadFilters = {
    search?: string;
    status?: LeadStatus | '';
    category?: string;
    city?: string;
    phone?: string;
    sort?: LeadSortColumn | '';
    direction?: 'asc' | 'desc' | '';
};

export type LeadFilterOptions = {
    statuses: LeadStatus[];
    categories: string[];
    cities: string[];
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

export type LeadImportPreview = {
    total: number;
    new: number;
    duplicated: number;
    invalid: number;
};

export type MessageTemplate = {
    id: number;
    name: string;
    content: string;
    channel: string;
    created_at: string;
    updated_at: string;
};

export type RenderedMessageTemplate = {
    id: number;
    name: string;
    renderedContent: string;
};

export type CampaignStatus =
    'draft' | 'running' | 'completed' | 'partial' | 'failed';

export type CampaignRecipientStatus =
    'pending' | 'processing' | 'sent' | 'failed' | 'unconfirmed' | 'skipped';

export type CampaignRecipientSkipReason =
    'opt_out' | 'repeated_number' | 'phone_changed';

export type Campaign = {
    id: number;
    name: string;
    status: CampaignStatus;
    delay_min_seconds: number;
    delay_max_seconds: number;
    recipients_count: number;
    sent_count: number;
    failed_count: number;
    unconfirmed_count: number;
    created_at: string;
    updated_at: string;
};

export type CampaignFilters = {
    search?: string;
    status?: CampaignStatus | '';
};

export type PulseWppErrorCode =
    | 'UNAUTHORIZED'
    | 'INVALID_REQUEST'
    | 'WHATSAPP_NOT_CONNECTED'
    | 'WHATSAPP_AUTH_REQUIRED'
    | 'MESSAGE_SEND_FAILED'
    | 'MESSAGE_SEND_UNCONFIRMED'
    | 'PROVIDER_UNAVAILABLE'
    | 'PROVIDER_UNREACHABLE'
    | 'NOT_GATEWAY_OWNER'
    | 'SEND_INTERRUPTED'
    | 'INTERNAL_ERROR';

export type CampaignRecipient = {
    id: number;
    lead_id: number | null;
    company_name: string;
    phone: string;
    status: CampaignRecipientStatus;
    error_code: PulseWppErrorCode | null;
    skip_reason: CampaignRecipientSkipReason | null;
    rendered_content: string;
};

export type CampaignRecipientFilters = {
    search?: string;
    status?: 'pending' | 'sent' | 'failed' | 'unconfirmed' | 'skipped' | '';
};

export type CampaignProgress = {
    sent: number;
    failed: number;
    unconfirmed: number;
    skipped: number;
    repeated: number;
    pending: number;
    total: number;
    status: CampaignStatus;
};

export type FailedCampaignRecipient = {
    id: number;
    lead_id: number | null;
    company_name: string;
    phone: string;
    error_code: string | null;
};

export type CampaignForEdit = {
    id: number;
    name: string;
    delay_min_seconds: number;
    delay_max_seconds: number;
    lead_ids: number[];
    messages: string[];
};

export type WhatsAppConnectionStatus =
    'disconnected' | 'connecting' | 'qr_required' | 'connected' | 'logged_out';

export type WhatsAppConnection = {
    status: WhatsAppConnectionStatus;
    phone: string | null;
    qr: string | null;
};

export type CadenceStatus = 'active' | 'replied' | 'removed' | 'closed';

export type LeadCadence = {
    /** Null when the Lead never entered the Cadence. */
    status: CadenceStatus | null;
    first_contact_at: string | null;
    last_contact_at: string | null;
    next_follow_up_on: string | null;
    current_step: number | null;
    total_steps: number;
    can_add: boolean;
    /** Chosen for automatic sending on its own. */
    is_automatic: boolean;
    automatic_for_all: boolean;
    /** The business's clock, for showing instants as its days. */
    timezone: string;
};

export type FollowUpAutomation = {
    automatic_for_all: boolean;
    /** "HH:mm" in Brasília time. */
    start_time: string;
    end_time: string;
    daily_limit: number;
};

export type CadenceStep = {
    day: number;
    content: string;
};

export type ResponseMode = 'automatic' | 'suggestion' | 'manual';

export type AgentSettings = {
    provider: string | null;
    model: string | null;
    base_url: string | null;
    region: string | null;
    name: string | null;
    tone: string | null;
    instructions: string | null;
    default_response_mode: ResponseMode;
    reply_delay_seconds: number;
};

/** ISO timestamps; `serverNow` is the server's clock when it was computed. */
export type AgentWait = {
    startedAt: string;
    dueAt: string;
    serverNow: string;
};

export type ConversationResponseMode = {
    /** Null while the Conversation follows the default. */
    selected: ResponseMode | null;
    default: ResponseMode;
};

export type AiProviderOption = {
    value: string;
    label: string;
    requiresBaseUrl: boolean;
    requiresRegion: boolean;
};

export type MessageDirection = 'inbound' | 'outbound';

export type MessageType = 'text' | 'audio' | 'image' | 'other';

export type MessageAuthor = 'user' | 'agent' | 'campaign' | 'follow_up';

export type MessageStatus = 'sent' | 'failed' | 'unconfirmed';

export type Message = {
    id: number;
    direction: MessageDirection;
    author: MessageAuthor | null;
    type: MessageType;
    content: string | null;
    media_label: string | null;
    status: MessageStatus;
    error_code: PulseWppErrorCode | null;
    /** A business's automation wrote it, so it does not count as a reply. */
    is_automated_greeting: boolean;
    sent_at: string;
};

/** Why the Conversation needs the User. */
export type AttentionRequest = {
    reason: string;
};

export type Conversation = {
    id: number;
    phone: string;
    lead: Pick<Lead, 'id' | 'company_name'> | null;
    last_message_at: string | null;
    attention_request?: AttentionRequest | null;
};

export type ConversationDetail = Omit<Conversation, 'lead'> & {
    lead: Omit<Lead, 'message_templates'> | null;
};

export type ConversationListItem = Conversation & {
    latest_message: Message | null;
    /** Only the Conversation list says it. */
    is_unread?: boolean;
};

export type Suggestion = {
    id: number;
    content: string;
    created_at: string;
};

export type PendingSuggestion = Suggestion & {
    conversation: Conversation;
};

/** Seconds between the messages of a bulk send. */
export type DelaySeconds = {
    floor: number;
    min: number;
    max: number;
};

export type DueFollowUp = {
    lead_id: number;
    company_name: string;
    phone: string;
    step: number;
    step_number: number;
    total_steps: number;
    due_on: string;
    is_overdue: boolean;
    content: string;
};

export type FollowUpBatchProgress = {
    sent: number;
    failed: number;
    unconfirmed: number;
    skipped: number;
    pending: number;
    total: number;
};

export type WhatsAppStatus = Pick<WhatsAppConnection, 'status' | 'phone'>;

export type FailedFollowUp = {
    id: number;
    lead_id: number;
    company_name: string;
    step_number: number;
    error_code: PulseWppErrorCode | null;
};

export type RunningSend = {
    type: 'campaign' | 'follow_up_batch';
    campaign_id: number | null;
    campaign_name: string | null;
    sent: number;
    failed: number;
    unconfirmed: number;
    pending: number;
    total: number;
};

export type CompanyKnowledgeDocument = {
    id: number;
    file_name: string;
    content: string;
};

export type CompanyKnowledge = {
    text: string | null;
    documents: CompanyKnowledgeDocument[];
    characters: number;
    maxCharacters: number;
    maxPdfKilobytes: number;
};

export type DashboardMetric = {
    value: number;
    previous: number | null;
};

export type DashboardOverview = {
    metrics: {
        total: DashboardMetric;
        new: DashboardMetric;
        negotiating: DashboardMetric;
        conversion: DashboardMetric;
    };
    series: { date: string; new: number; contacted: number }[];
    funnel: {
        new: number;
        contacted: number;
        negotiating: number;
        won: number;
    };
};

export type DashboardActivity = {
    type: 'lead_created' | 'message_sent' | 'reply_received';
    lead_id: number;
    company_name: string;
    occurred_at: string;
};

export type DashboardPipelineColumn = {
    status: LeadStatus;
    total: number;
    leads: {
        id: number;
        company_name: string;
        detail: string | null;
        direction: 'inbound' | 'outbound' | null;
        last_activity_at: string;
    }[];
};
