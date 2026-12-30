class DashboardBusiness {
  const DashboardBusiness({
    required this.id,
    required this.name,
    required this.currency,
    required this.timezone,
  });

  final int id;
  final String name;
  final String currency;
  final String timezone;

  factory DashboardBusiness.fromJson(Map<String, dynamic> json) {
    final id = _asInt(json['id']);

    if (id == null || json['name'] is! String) {
      throw const FormatException('Invalid dashboard business.');
    }

    return DashboardBusiness(
      id: id,
      name: json['name'] as String,
      currency: json['currency'] as String? ?? 'NGN',
      timezone: json['timezone'] as String? ?? 'UTC',
    );
  }
}

class DashboardMetric {
  const DashboardMetric({required this.available, this.amount, this.count});

  final bool available;
  final String? amount;
  final int? count;

  factory DashboardMetric.fromJson(Map<String, dynamic> json) {
    final available = json['available'];

    if (available is! bool) {
      throw const FormatException('Invalid dashboard metric availability.');
    }

    return DashboardMetric(
      available: available,
      amount: _asOptionalString(json['amount']),
      count: _asInt(json['count']),
    );
  }
}

class DashboardSale {
  const DashboardSale({
    required this.id,
    required this.saleNumber,
    required this.totalAmount,
    required this.currency,
    this.customerName,
    this.soldAt,
  });

  final int id;
  final String saleNumber;
  final String totalAmount;
  final String currency;
  final String? customerName;
  final DateTime? soldAt;

  factory DashboardSale.fromJson(Map<String, dynamic> json) {
    final id = _asInt(json['id']);
    final saleNumber = json['sale_number'];
    final totalAmount = json['total_amount'];

    if (id == null || saleNumber is! String || totalAmount == null) {
      throw const FormatException('Invalid recent sale in dashboard.');
    }

    final soldAtValue = json['sold_at'];

    return DashboardSale(
      id: id,
      saleNumber: saleNumber,
      customerName: _asOptionalString(json['customer_name']),
      totalAmount: totalAmount.toString(),
      currency: json['currency'] as String? ?? 'NGN',
      soldAt: soldAtValue is String ? DateTime.tryParse(soldAtValue) : null,
    );
  }
}

class DashboardSummary {
  const DashboardSummary({
    required this.business,
    required this.today,
    required this.timezone,
    required this.salesToday,
    required this.lowStockProducts,
    required this.openPurchases,
    required this.activeProducts,
    required this.recentSalesAvailable,
    required this.recentSales,
  });

  final DashboardBusiness business;
  final String today;
  final String timezone;
  final DashboardMetric salesToday;
  final DashboardMetric lowStockProducts;
  final DashboardMetric openPurchases;
  final DashboardMetric activeProducts;
  final bool recentSalesAvailable;
  final List<DashboardSale>? recentSales;

  factory DashboardSummary.fromJson(Map<String, dynamic> json) {
    final data = _asMap(json['data'], 'data');
    final business = DashboardBusiness.fromJson(
      _asMap(data['business'], 'business'),
    );
    final date = _asMap(data['date'], 'date');
    final metrics = _asMap(data['metrics'], 'metrics');
    final recent = _asMap(data['recent_sales'], 'recent_sales');

    final today = date['today'];
    final timezone = date['timezone'];
    final recentAvailable = recent['available'];

    if (today is! String || timezone is! String || recentAvailable is! bool) {
      throw const FormatException('Invalid dashboard date or activity data.');
    }

    List<DashboardSale>? sales;

    if (recentAvailable) {
      final rawItems = recent['items'];

      if (rawItems is! List) {
        throw const FormatException('Invalid recent sales collection.');
      }

      sales = rawItems
          .map(
            (item) =>
                DashboardSale.fromJson(_asMap(item, 'recent_sales.items')),
          )
          .toList(growable: false);
    }

    return DashboardSummary(
      business: business,
      today: today,
      timezone: timezone,
      salesToday: DashboardMetric.fromJson(
        _asMap(metrics['sales_today'], 'sales_today'),
      ),
      lowStockProducts: DashboardMetric.fromJson(
        _asMap(metrics['low_stock_products'], 'low_stock_products'),
      ),
      openPurchases: DashboardMetric.fromJson(
        _asMap(metrics['open_purchases'], 'open_purchases'),
      ),
      activeProducts: DashboardMetric.fromJson(
        _asMap(metrics['active_products'], 'active_products'),
      ),
      recentSalesAvailable: recentAvailable,
      recentSales: sales,
    );
  }
}

Map<String, dynamic> _asMap(Object? value, String field) {
  if (value is Map<String, dynamic>) {
    return value;
  }

  if (value is Map) {
    return value.map((key, value) => MapEntry(key.toString(), value));
  }

  throw FormatException('Invalid $field object in dashboard response.');
}

int? _asInt(Object? value) {
  if (value is int) {
    return value;
  }

  if (value is num) {
    return value.toInt();
  }

  if (value is String) {
    return int.tryParse(value);
  }

  return null;
}

String? _asOptionalString(Object? value) {
  if (value == null) {
    return null;
  }

  if (value is String || value is num) {
    return value.toString();
  }

  return null;
}
