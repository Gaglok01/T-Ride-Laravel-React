import axiosInstance from '@/lib/axios';

export interface PricingRule {
    id: number;
    name: string;
    country?: string | null;
    country_code?: string | null;
    currency: string;
    distance_unit: 'km' | 'mile';
    base_fare: number | string;
    per_km?: number | string | null;
    per_mile?: number | string | null;
    per_minute: number | string;
    min_fare: number | string;
    price_multiplier: number | string;
    surge_multiplier: number | string;
    status: 'active' | 'inactive';
}

class PricingRuleService {
    async getPricingRules(params?: any): Promise<PricingRule[]> {
        const response = await axiosInstance.get('/admin/pricing-rules', { params });
        return response.data.data;
    }

    async createPricingRule(data: Partial<PricingRule>): Promise<PricingRule> {
        const response = await axiosInstance.post('/admin/pricing-rules', data);
        return response.data.data;
    }

    async updatePricingRule(id: number, data: Partial<PricingRule>): Promise<PricingRule> {
        const response = await axiosInstance.put(`/admin/pricing-rules/${id}`, data);
        return response.data.data;
    }

    async deletePricingRule(id: number): Promise<void> {
        await axiosInstance.delete(`/admin/pricing-rules/${id}`);
    }
}

export default new PricingRuleService();
