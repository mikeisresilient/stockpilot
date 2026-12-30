import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/purchases/domain/purchase.dart';

void main() {
  group('PurchaseRecord', () {
    test('parses purchase totals, supplier and order lines', () {
      final purchase = PurchaseRecord.fromJson({
        'id': 12,
        'purchase_number': 'PO-20261228-001',
        'status': 'ordered',
        'payment_status': 'unpaid',
        'currency': 'NGN',
        'subtotal': '12500.00',
        'total_amount': '12500.00',
        'amount_paid': '0.00',
        'order_date': '2026-12-28',
        'supplier': {'id': 4, 'name': 'Test Supplier'},
        'creator': {'id': 1, 'name': 'Owner'},
        'items_count': 1,
        'items': [
          {
            'id': 30,
            'product_name': 'Rice',
            'product_sku': 'RICE-01',
            'unit': 'bag',
            'quantity_ordered': '5.000',
            'quantity_received': '0.000',
            'unit_cost': '2500.00',
            'line_total': '12500.00',
          },
        ],
      });

      expect(purchase.id, 12);
      expect(purchase.purchaseNumber, 'PO-20261228-001');
      expect(purchase.supplierName, 'Test Supplier');
      expect(purchase.items.single.productName, 'Rice');
      expect(purchase.balanceDue, '12500.00');
      expect(purchase.items.single.outstandingQuantity, 5);
      expect(purchase.canCancel, isTrue);
    });

    test('calculates outstanding balance after partial payment', () {
      final purchase = PurchaseRecord.fromJson({
        'id': 2,
        'purchase_number': 'PO-2',
        'status': 'ordered',
        'payment_status': 'partially_paid',
        'currency': 'NGN',
        'subtotal': '500.00',
        'total_amount': '500.00',
        'amount_paid': '125.50',
        'order_date': '2026-12-28',
        'payments': [
          {'method': 'bank_transfer', 'amount': '125.50'},
        ],
      });

      expect(purchase.balanceDue, '374.50');
      expect(purchase.canCancel, isFalse);
    });

    test('parses receipt and payment history', () {
      final purchase = PurchaseRecord.fromJson({
        'id': 3,
        'purchase_number': 'PO-3',
        'status': 'partially_received',
        'payment_status': 'paid',
        'currency': 'NGN',
        'subtotal': '100.00',
        'total_amount': '100.00',
        'amount_paid': '100.00',
        'receipts': [
          {
            'receipt_number': 'GRN-001',
            'received_at': '2026-12-28T10:00:00Z',
            'location': {'id': 1, 'name': 'Main Store'},
            'items': [],
          },
        ],
        'payments': [
          {'method': 'cash', 'amount': '100.00'},
        ],
      });

      expect(purchase.receipts.single.receiptNumber, 'GRN-001');
      expect(purchase.receipts.single.locationName, 'Main Store');
      expect(purchase.payments.single.amount, '100.00');
      expect(purchase.canCancel, isFalse);
    });
  });

  test('parses paginated purchase responses', () {
    final page = PurchasePage.fromJson({
      'data': [
        {
          'id': 1,
          'purchase_number': 'PO-1',
          'status': 'ordered',
          'payment_status': 'unpaid',
          'currency': 'NGN',
          'subtotal': '10.00',
          'total_amount': '10.00',
          'amount_paid': '0.00',
          'supplier': {'name': 'Supplier'},
        },
      ],
      'meta': {'current_page': 2, 'last_page': 4, 'total': 61},
    });

    expect(page.items, hasLength(1));
    expect(page.currentPage, 2);
    expect(page.lastPage, 4);
    expect(page.total, 61);
  });
}
