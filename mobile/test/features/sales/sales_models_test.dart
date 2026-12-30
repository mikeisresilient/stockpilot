import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/sales/domain/sale.dart';
import 'package:mobile/features/sales/domain/sales_catalog.dart';

void main() {
  group('SaleRecord', () {
    test('parses sale summary and calculates balance due exactly', () {
      final sale = SaleRecord.fromJson({
        'id': 14,
        'sale_number': 'SL-000014',
        'status': 'completed',
        'payment_status': 'partially_paid',
        'currency': 'NGN',
        'subtotal': '1500.00',
        'discount_amount': '100.00',
        'tax_amount': '0.00',
        'total_amount': '1400.00',
        'amount_paid': '500.00',
        'customer_name': 'Ada',
        'sold_at': '2026-12-28T09:00:00Z',
      });

      expect(sale.id, 14);
      expect(sale.saleNumber, 'SL-000014');
      expect(sale.totalAmount, '1400.00');
      expect(sale.amountPaid, '500.00');
      expect(sale.balanceDue, '900.00');
      expect(sale.isPaid, isFalse);
    });

    test('parses receipt items and payment history', () {
      final sale = SaleRecord.fromJson({
        'id': 15,
        'sale_number': 'SL-000015',
        'status': 'completed',
        'payment_status': 'paid',
        'currency': 'NGN',
        'subtotal': '125.00',
        'discount_amount': '0.00',
        'tax_amount': '0.00',
        'total_amount': '125.00',
        'amount_paid': '125.00',
        'items': [
          {
            'product_name': 'Wireless Mouse',
            'product_sku': 'MOUSE-01',
            'product_unit': 'piece',
            'quantity': '2.000',
            'unit_price': '62.50',
            'line_total': '125.00',
          },
        ],
        'payments': [
          {
            'method': 'cash',
            'amount': '125.00',
            'tendered_amount': '130.00',
            'change_amount': '5.00',
            'reference': null,
            'paid_at': '2026-12-28T09:00:00Z',
          },
        ],
      });

      expect(sale.items, hasLength(1));
      expect(sale.items.first.productName, 'Wireless Mouse');
      expect(sale.items.first.quantity, '2.000');
      expect(sale.payments, hasLength(1));
      expect(sale.payments.first.method, 'cash');
      expect(sale.payments.first.changeAmount, '5.00');
      expect(sale.isPaid, isTrue);
      expect(sale.balanceDue, '0.00');
    });

    test('parses paginated sales response', () {
      final page = SalesPage.fromJson({
        'data': [
          {
            'id': 1,
            'sale_number': 'SL-001',
            'status': 'completed',
            'payment_status': 'paid',
            'currency': 'NGN',
            'subtotal': '20.00',
            'discount_amount': '0.00',
            'tax_amount': '0.00',
            'total_amount': '20.00',
            'amount_paid': '20.00',
          },
        ],
        'meta': {'current_page': 1, 'last_page': 3, 'total': 41},
      });

      expect(page.items, hasLength(1));
      expect(page.currentPage, 1);
      expect(page.lastPage, 3);
      expect(page.total, 41);
    });

    test('rejects a sale without an ID or sale number', () {
      expect(
        () => SaleRecord.fromJson({'status': 'completed'}),
        throwsFormatException,
      );
    });
  });

  group('Sales checkout catalogue', () {
    test('parses products, locations and customers', () {
      final catalog = SalesCheckoutCatalog.fromResponses(
        products: [
          {
            'id': 1,
            'name': 'Rice 50kg',
            'sku': 'RICE-50',
            'selling_price': '85000.00',
            'unit': 'bag',
          },
        ],
        locations: [
          {'id': 5, 'name': 'Main Store', 'is_default': true},
        ],
        customers: [
          {'id': 7, 'name': 'Ada Lovelace', 'phone': '08012345678'},
        ],
      );

      expect(catalog.products.first.sellingPrice, '85000.00');
      expect(catalog.locations.first.isDefault, isTrue);
      expect(catalog.customers.first.name, 'Ada Lovelace');
    });
  });

  group('SalesQuery', () {
    test('supports value equality for provider caching', () {
      const first = SalesQuery(businessId: 1, page: 1, status: 'completed');
      const second = SalesQuery(businessId: 1, page: 1, status: 'completed');

      expect(first, second);
      expect(first.hashCode, second.hashCode);
    });
  });
}
