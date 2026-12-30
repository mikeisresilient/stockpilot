import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/reports/domain/reports_summary.dart';

void main() {
  group('ReportsSummary', () {
    test('parses available sales, purchases and inventory sections', () {
      final summary = ReportsSummary.fromJson(_response());

      expect(summary.business.id, 12);
      expect(summary.business.currency, 'NGN');
      expect(summary.period.from, '2026-12-01');
      expect(summary.sales.available, isTrue);
      expect(summary.sales.metrics!.saleCount, 3);
      expect(summary.sales.metrics!.revenue, '1250.00');
      expect(summary.sales.metrics!.topProducts.single.productName, 'Rice');
      expect(summary.purchases.metrics!.openOrders, 2);
      expect(summary.inventory.metrics!.lowStockLines, 4);
      expect(summary.inventory.metrics!.movements.single.type, 'receipt');
    });

    test('keeps unavailable sections empty without parsing metrics', () {
      final payload = _response();
      final data = payload['data'] as Map<String, dynamic>;
      final sections = data['sections'] as Map<String, dynamic>;
      final salesSection = sections['sales'] as Map;
      salesSection['available'] = false;
      salesSection.remove('metrics');

      final purchasesSection = sections['purchases'] as Map;
      purchasesSection['available'] = false;
      purchasesSection.remove('metrics');

      final summary = ReportsSummary.fromJson(payload);

      expect(summary.sales.available, isFalse);
      expect(summary.sales.metrics, isNull);
      expect(summary.purchases.available, isFalse);
      expect(summary.purchases.metrics, isNull);
      expect(summary.inventory.available, isTrue);
    });

    test('rejects malformed section availability', () {
      final payload = _response();
      final data = payload['data'] as Map<String, dynamic>;
      final sections = data['sections'] as Map<String, dynamic>;
      sections['sales'] = {'available': 'yes', 'metrics': {}};

      expect(
        () => ReportsSummary.fromJson(payload),
        throwsA(isA<FormatException>()),
      );
    });
  });
}

Map<String, dynamic> _response() {
  return {
    'message': 'Reports retrieved successfully.',
    'data': {
      'business': {'id': 12, 'name': 'StockPilot Store', 'currency': 'NGN'},
      'date': {
        'from': '2026-12-01',
        'to': '2026-12-29',
        'timezone': 'Africa/Lagos',
      },
      'sections': {
        'sales': {
          'available': true,
          'metrics': {
            'sale_count': 3,
            'revenue': '1250.00',
            'subtotal': '1300.00',
            'discounts': '50.00',
            'taxes': '0.00',
            'amount_paid_on_sales': '1000.00',
            'payments_collected_during_period': '1000.00',
            'outstanding_balance_on_period_sales': '250.00',
            'average_sale_value': '416.67',
            'top_products': [
              {
                'product_name': 'Rice',
                'quantity_sold': '5.000',
                'revenue': '1250.00',
              },
            ],
          },
        },
        'purchases': {
          'available': true,
          'metrics': {
            'order_count': 4,
            'order_value': '2400.00',
            'open_orders': 2,
            'cancelled_orders': 1,
            'amount_paid_on_period_orders': '1200.00',
            'payments_made_during_period': '1200.00',
            'outstanding_balance_on_period_orders': '1200.00',
          },
        },
        'inventory': {
          'available': true,
          'metrics': {
            'current_snapshot': {
              'as_of': '2026-12-29T10:00:00+01:00',
              'stock_lines': 18,
              'total_units': '160.500',
              'low_stock_lines': 4,
            },
            'movement_activity': [
              {'type': 'receipt', 'count': 2, 'quantity': '25.000'},
            ],
          },
        },
      },
    },
  };
}
