import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/dashboard/domain/dashboard_summary.dart';

void main() {
  group('DashboardSummary', () {
    test('parses available metrics and recent sales', () {
      final summary = DashboardSummary.fromJson({
        'data': {
          'business': {
            'id': 12,
            'name': 'Main Store',
            'currency': 'NGN',
            'timezone': 'Africa/Lagos',
          },
          'date': {'today': '2026-12-27', 'timezone': 'Africa/Lagos'},
          'metrics': {
            'sales_today': {'available': true, 'amount': '1250.50', 'count': 3},
            'low_stock_products': {'available': true, 'count': 2},
            'open_purchases': {'available': true, 'count': 1},
            'active_products': {'available': true, 'count': 18},
          },
          'recent_sales': {
            'available': true,
            'items': [
              {
                'id': 7,
                'sale_number': 'SL-0007',
                'customer_name': 'Ada',
                'total_amount': '500.00',
                'currency': 'NGN',
                'sold_at': '2026-12-27T10:30:00.000000Z',
              },
            ],
          },
        },
      });

      expect(summary.business.id, 12);
      expect(summary.business.name, 'Main Store');
      expect(summary.today, '2026-12-27');
      expect(summary.salesToday.available, isTrue);
      expect(summary.salesToday.amount, '1250.50');
      expect(summary.salesToday.count, 3);
      expect(summary.lowStockProducts.count, 2);
      expect(summary.openPurchases.count, 1);
      expect(summary.activeProducts.count, 18);
      expect(summary.recentSales, hasLength(1));
      expect(summary.recentSales!.first.saleNumber, 'SL-0007');
      expect(summary.recentSales!.first.customerName, 'Ada');
    });

    test('preserves unavailable permissions as null values', () {
      final summary = DashboardSummary.fromJson({
        'data': {
          'business': {
            'id': 12,
            'name': 'Main Store',
            'currency': 'NGN',
            'timezone': 'Africa/Lagos',
          },
          'date': {'today': '2026-12-27', 'timezone': 'Africa/Lagos'},
          'metrics': {
            'sales_today': {'available': true, 'amount': '0.00', 'count': 0},
            'low_stock_products': {'available': true, 'count': 0},
            'open_purchases': {'available': false, 'count': null},
            'active_products': {'available': true, 'count': 0},
          },
          'recent_sales': {'available': false, 'items': null},
        },
      });

      expect(summary.openPurchases.available, isFalse);
      expect(summary.openPurchases.count, isNull);
      expect(summary.recentSalesAvailable, isFalse);
      expect(summary.recentSales, isNull);
    });

    test('rejects an invalid dashboard response', () {
      expect(
        () => DashboardSummary.fromJson({'data': null}),
        throwsFormatException,
      );
    });
  });
}
