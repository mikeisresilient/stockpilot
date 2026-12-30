class ReportsBusiness {
  const ReportsBusiness({
    required this.id,
    required this.name,
    required this.currency,
  });

  final int id;
  final String name;
  final String currency;

  factory ReportsBusiness.fromJson(Map<String, dynamic> json) {
    final id = _asInt(json['id']);
    final name = json['name'];

    if (id == null || name is! String) {
      throw const FormatException('Invalid reports business.');
    }

    return ReportsBusiness(
      id: id,
      name: name,
      currency: _asString(json['currency'], fallback: 'NGN'),
    );
  }
}

class ReportsPeriod {
  const ReportsPeriod({
    required this.from,
    required this.to,
    required this.timezone,
  });

  final String from;
  final String to;
  final String timezone;

  factory ReportsPeriod.fromJson(Map<String, dynamic> json) {
    final from = json['from'];
    final to = json['to'];
    final timezone = json['timezone'];

    if (from is! String || to is! String || timezone is! String) {
      throw const FormatException('Invalid reports date period.');
    }

    return ReportsPeriod(from: from, to: to, timezone: timezone);
  }
}

class ReportSection<T> {
  const ReportSection({required this.available, this.metrics});

  final bool available;
  final T? metrics;
}

class SalesReport {
  const SalesReport({
    required this.saleCount,
    required this.revenue,
    required this.subtotal,
    required this.discounts,
    required this.taxes,
    required this.amountPaidOnSales,
    required this.paymentsCollected,
    required this.outstandingBalance,
    required this.averageSaleValue,
    required this.topProducts,
  });

  final int saleCount;
  final String revenue;
  final String subtotal;
  final String discounts;
  final String taxes;
  final String amountPaidOnSales;
  final String paymentsCollected;
  final String outstandingBalance;
  final String averageSaleValue;
  final List<ReportTopProduct> topProducts;

  factory SalesReport.fromJson(Map<String, dynamic> json) {
    final rawProducts = json['top_products'];
    if (rawProducts is! List) {
      throw const FormatException('Invalid top products collection.');
    }

    return SalesReport(
      saleCount: _asInt(json['sale_count']) ?? 0,
      revenue: _asString(json['revenue']),
      subtotal: _asString(json['subtotal']),
      discounts: _asString(json['discounts']),
      taxes: _asString(json['taxes']),
      amountPaidOnSales: _asString(json['amount_paid_on_sales']),
      paymentsCollected: _asString(json['payments_collected_during_period']),
      outstandingBalance: _asString(
        json['outstanding_balance_on_period_sales'],
      ),
      averageSaleValue: _asString(json['average_sale_value']),
      topProducts: rawProducts
          .map(
            (item) =>
                ReportTopProduct.fromJson(_asMap(item, 'top_products item')),
          )
          .toList(growable: false),
    );
  }
}

class ReportTopProduct {
  const ReportTopProduct({
    required this.productName,
    required this.quantitySold,
    required this.revenue,
  });

  final String productName;
  final String quantitySold;
  final String revenue;

  factory ReportTopProduct.fromJson(Map<String, dynamic> json) {
    final name = json['product_name'];
    if (name is! String) {
      throw const FormatException('Invalid top product name.');
    }

    return ReportTopProduct(
      productName: name,
      quantitySold: _asString(json['quantity_sold']),
      revenue: _asString(json['revenue']),
    );
  }
}

class PurchasesReport {
  const PurchasesReport({
    required this.orderCount,
    required this.orderValue,
    required this.openOrders,
    required this.cancelledOrders,
    required this.amountPaidOnPeriodOrders,
    required this.paymentsMade,
    required this.outstandingBalance,
  });

  final int orderCount;
  final String orderValue;
  final int openOrders;
  final int cancelledOrders;
  final String amountPaidOnPeriodOrders;
  final String paymentsMade;
  final String outstandingBalance;

  factory PurchasesReport.fromJson(Map<String, dynamic> json) {
    return PurchasesReport(
      orderCount: _asInt(json['order_count']) ?? 0,
      orderValue: _asString(json['order_value']),
      openOrders: _asInt(json['open_orders']) ?? 0,
      cancelledOrders: _asInt(json['cancelled_orders']) ?? 0,
      amountPaidOnPeriodOrders: _asString(json['amount_paid_on_period_orders']),
      paymentsMade: _asString(json['payments_made_during_period']),
      outstandingBalance: _asString(
        json['outstanding_balance_on_period_orders'],
      ),
    );
  }
}

class InventoryReport {
  const InventoryReport({
    required this.asOf,
    required this.stockLines,
    required this.totalUnits,
    required this.lowStockLines,
    required this.movements,
  });

  final String? asOf;
  final int stockLines;
  final String totalUnits;
  final int lowStockLines;
  final List<InventoryMovementSummary> movements;

  factory InventoryReport.fromJson(Map<String, dynamic> json) {
    final snapshot = _asMap(json['current_snapshot'], 'current_snapshot');
    final rawMovements = json['movement_activity'];

    if (rawMovements is! List) {
      throw const FormatException('Invalid inventory movement collection.');
    }

    return InventoryReport(
      asOf: snapshot['as_of'] is String ? snapshot['as_of'] as String : null,
      stockLines: _asInt(snapshot['stock_lines']) ?? 0,
      totalUnits: _asString(snapshot['total_units']),
      lowStockLines: _asInt(snapshot['low_stock_lines']) ?? 0,
      movements: rawMovements
          .map(
            (item) => InventoryMovementSummary.fromJson(
              _asMap(item, 'movement_activity item'),
            ),
          )
          .toList(growable: false),
    );
  }
}

class InventoryMovementSummary {
  const InventoryMovementSummary({
    required this.type,
    required this.count,
    required this.quantity,
  });

  final String type;
  final int count;
  final String quantity;

  factory InventoryMovementSummary.fromJson(Map<String, dynamic> json) {
    final type = json['type'];
    if (type is! String) {
      throw const FormatException('Invalid inventory movement type.');
    }

    return InventoryMovementSummary(
      type: type,
      count: _asInt(json['count']) ?? 0,
      quantity: _asString(json['quantity']),
    );
  }
}

class ReportsSummary {
  const ReportsSummary({
    required this.business,
    required this.period,
    required this.sales,
    required this.purchases,
    required this.inventory,
  });

  final ReportsBusiness business;
  final ReportsPeriod period;
  final ReportSection<SalesReport> sales;
  final ReportSection<PurchasesReport> purchases;
  final ReportSection<InventoryReport> inventory;

  factory ReportsSummary.fromJson(Map<String, dynamic> json) {
    final data = _asMap(json['data'], 'data');
    final rawSections = _asMap(data['sections'], 'sections');
    final salesJson = _asMap(rawSections['sales'], 'sales');
    final purchasesJson = _asMap(rawSections['purchases'], 'purchases');
    final inventoryJson = _asMap(rawSections['inventory'], 'inventory');

    return ReportsSummary(
      business: ReportsBusiness.fromJson(_asMap(data['business'], 'business')),
      period: ReportsPeriod.fromJson(_asMap(data['date'], 'date')),
      sales: _parseSection<SalesReport>(salesJson, SalesReport.fromJson),
      purchases: _parseSection<PurchasesReport>(
        purchasesJson,
        PurchasesReport.fromJson,
      ),
      inventory: _parseSection<InventoryReport>(
        inventoryJson,
        InventoryReport.fromJson,
      ),
    );
  }
}

ReportSection<T> _parseSection<T>(
  Map<String, dynamic> json,
  T Function(Map<String, dynamic>) parse,
) {
  final available = json['available'];
  if (available is! bool) {
    throw const FormatException('Invalid report section availability.');
  }

  if (!available) {
    return ReportSection<T>(available: false);
  }

  return ReportSection<T>(
    available: true,
    metrics: parse(_asMap(json['metrics'], 'section metrics')),
  );
}

Map<String, dynamic> _asMap(Object? value, String field) {
  if (value is Map<String, dynamic>) {
    return value;
  }

  if (value is Map) {
    return value.map((key, item) => MapEntry(key.toString(), item));
  }

  throw FormatException('Invalid $field object in reports response.');
}

int? _asInt(Object? value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value);
  return null;
}

String _asString(Object? value, {String fallback = '0.00'}) {
  if (value == null) return fallback;
  if (value is String || value is num) return value.toString();
  return fallback;
}
