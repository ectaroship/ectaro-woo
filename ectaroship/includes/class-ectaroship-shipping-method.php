<?php
defined('ABSPATH') || exit;

/**
 * EC-1623 spike: the Ectaroship shipping method. calculate_shipping() will call
 * POST {api}/v3/woocommerce/shipping-rates/{token}; the spike answers with fixed mock rates.
 */
class Ectaroship_Shipping_Method extends WC_Shipping_Method
{
    public function __construct($instance_id = 0)
    {
        parent::__construct($instance_id);
        $this->id                 = 'ectaroship';
        $this->method_title       = __('Ectaroship', 'ectaroship');
        $this->method_description = __('Live shipping rates and pickup points from Ectaroship.', 'ectaroship');
        $this->supports           = ['shipping-zones', 'instance-settings'];
        $this->title              = 'Ectaroship';
        $this->enabled            = 'yes';
        $this->init_form_fields();
        $this->init_settings();
    }

    public function calculate_shipping($package = [])
    {
        foreach ($this->mock_rates($package) as $rate) {
            $meta = ['ect_service_id' => (string) $rate['serviceId']];
            if (!empty($rate['pickupCarrier'])) {
                $meta['ect_pickup_carrier'] = $rate['pickupCarrier'];
                $meta['ect_points']         = wp_json_encode($rate['pickupLocations']);
            }
            $this->add_rate([
                'id'        => $this->get_rate_id((string) $rate['serviceId']),
                'label'     => $rate['title'],
                'cost'      => $rate['price'],
                'meta_data' => $meta,
                'package'   => $package,
            ]);
        }
    }

    /** Mock answer in the shape the Java adapter will return. */
    private function mock_rates(array $package): array
    {
        $pc = $package['destination']['postcode'] ?? '';
        return [
            ['serviceId' => 3085, 'title' => 'PostNL Standaard', 'price' => 6.25],
            ['serviceId' => 171, 'title' => 'DPD Pickup', 'price' => 4.95, 'pickupCarrier' => 'DPD',
                'pickupLocations' => [
                    ['id' => '7876505156495', 'alias' => '1001', 'name' => 'Primera ' . $pc, 'street' => 'Damstraat', 'houseNo' => '1', 'postalCode' => $pc, 'city' => 'Amsterdam', 'countryCode' => 'NL', 'distanceKm' => 0.4],
                    ['id' => '7876505156496', 'alias' => '1002', 'name' => 'Bruna Centrum', 'street' => 'Kalverstraat', 'houseNo' => '20', 'postalCode' => $pc, 'city' => 'Amsterdam', 'countryCode' => 'NL', 'distanceKm' => 0.9],
                ]],
        ];
    }
}
