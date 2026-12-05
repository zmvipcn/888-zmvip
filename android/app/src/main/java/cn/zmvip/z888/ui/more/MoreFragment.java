package cn.zmvip.z888.ui.more;

import android.content.Intent;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.view.LayoutInflater;
import android.view.View;
import android.view.ViewGroup;
import android.widget.TextView;

import androidx.annotation.NonNull;
import androidx.annotation.Nullable;
import androidx.coordinatorlayout.widget.CoordinatorLayout;
import androidx.core.widget.NestedScrollView;
import androidx.fragment.app.Fragment;
import androidx.recyclerview.widget.LinearLayoutManager;
import androidx.recyclerview.widget.RecyclerView;

import com.google.android.material.floatingactionbutton.FloatingActionButton;
import com.google.android.material.tabs.TabLayout;

import java.util.ArrayList;
import java.util.List;
import java.util.Map;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

import cn.zmvip.z888.R;
import cn.zmvip.z888.api.ApiService;
import cn.zmvip.z888.model.ApiResponse;
import cn.zmvip.z888.model.DailyAsset;
import cn.zmvip.z888.utils.PreferenceManager;
import cn.zmvip.z888.model.FundRecord;
import cn.zmvip.z888.model.Investor;
import cn.zmvip.z888.model.TTradingNote;
import cn.zmvip.z888.model.Transfer;
import cn.zmvip.z888.ui.adapter.AssetAdapter;
import cn.zmvip.z888.ui.adapter.FundAdapter;
import cn.zmvip.z888.ui.adapter.HoldingAdapter;
import cn.zmvip.z888.ui.adapter.InvestorAdapter;
import cn.zmvip.z888.ui.adapter.TransferAdapter;
import cn.zmvip.z888.ui.adapter.TTradingNoteAdapter;
import cn.zmvip.z888.ui.home.InvestFundDetailActivity;
import cn.zmvip.z888.utils.FormatUtils;
import cn.zmvip.z888.model.Holding;
import cn.zmvip.z888.model.PersonalInvestTransfer;
import cn.zmvip.z888.ui.adapter.PersonalInvestTransferAdapter;

public class MoreFragment extends Fragment {

    private TextView tvDividendTotalAsset;
    private TextView tvDividendProfit;
    private TextView tvDividendNetValueTotal;
    private TextView tvDividendInvestorTotal;

    private TabLayout tabLayout;
    private RecyclerView rvMyInvestors;
    private RecyclerView rvInvestRecords;
    private RecyclerView rvMyTransfers;
    private RecyclerView rvHoldings;
    private RecyclerView rvTTradingNotes;
    private View layoutHoldingsPlaceholder;

    private NestedScrollView nestedScrollView;
    private FloatingActionButton fabScrollTop;

    private InvestorAdapter investorAdapter;
    private FundAdapter fundAdapter;
    private PersonalInvestTransferAdapter personalInvestTransferAdapter;
    private AssetAdapter assetAdapter;
    private HoldingAdapter holdingAdapter;
    private TTradingNoteAdapter tTradingNoteAdapter;

    private ExecutorService executor;
    private Handler handler;

    @Override
    public void onCreate(@Nullable Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        android.util.Log.d("MoreFragment", "===== onCreate =====");
    }

    @Nullable
    @Override
    public View onCreateView(@NonNull LayoutInflater inflater, @Nullable ViewGroup container, @Nullable Bundle savedInstanceState) {
        android.util.Log.d("MoreFragment", "===== onCreateView =====");
        return inflater.inflate(R.layout.fragment_more, container, false);
    }

    @Override
    public void onViewCreated(@NonNull View view, @Nullable Bundle savedInstanceState) {
        super.onViewCreated(view, savedInstanceState);
        android.util.Log.d("MoreFragment", "===== onViewCreated =====");

        executor = Executors.newSingleThreadExecutor();
        handler = new Handler(Looper.getMainLooper());

        android.util.Log.d("MoreFragment", "开始初始化视图...");
        initViews(view);
        android.util.Log.d("MoreFragment", "开始设置标签页...");
        int userId = PreferenceManager.getUserId();
        android.util.Log.d("MoreFragment", "当前登录用户ID: " + userId);
        String token = PreferenceManager.getToken();
        android.util.Log.d("MoreFragment", "当前登录Token: " + (token != null && !token.isEmpty() ? token.substring(0, Math.min(20, token.length())) + "..." : "null"));

        setupTabs();
        android.util.Log.d("MoreFragment", "开始设置适配器...");
        setupAdapters();
        android.util.Log.d("MoreFragment", "开始加载分红数据...");
        loadDividendData();
        android.util.Log.d("MoreFragment", "开始加载所有数据...");
        loadAllData();
        android.util.Log.d("MoreFragment", "===== onViewCreated 结束 =====");
    }

    @Override
    public void onStart() {
        super.onStart();
        android.util.Log.d("MoreFragment", "===== onStart =====");
    }

    @Override
    public void onResume() {
        super.onResume();
        android.util.Log.d("MoreFragment", "===== onResume =====");
    }

    private void initViews(View view) {
        tvDividendTotalAsset = view.findViewById(R.id.tvDividendTotalAsset);
        tvDividendProfit = view.findViewById(R.id.tvDividendProfit);
        tvDividendNetValueTotal = view.findViewById(R.id.tvDividendNetValueTotal);
        tvDividendInvestorTotal = view.findViewById(R.id.tvDividendInvestorTotal);

        tabLayout = view.findViewById(R.id.tabLayout);
        rvMyInvestors = view.findViewById(R.id.rvMyInvestors);
        rvInvestRecords = view.findViewById(R.id.rvInvestRecords);
        rvMyTransfers = view.findViewById(R.id.rvMyTransfers);
        rvHoldings = view.findViewById(R.id.rvHoldings);
        rvTTradingNotes = view.findViewById(R.id.rvTTradingNotes);
        layoutHoldingsPlaceholder = view.findViewById(R.id.layoutHoldingsPlaceholder);

        nestedScrollView = view.findViewById(R.id.nestedScrollView);
        fabScrollTop = view.findViewById(R.id.fabScrollTop);

        View menuFundProduct = view.findViewById(R.id.menuFundProduct);
        View menuMyInvestors = view.findViewById(R.id.menuMyInvestors);
        View menuReserved = view.findViewById(R.id.menuReserved);

        if (menuFundProduct != null) {
            menuFundProduct.setOnClickListener(v -> {
                Intent intent = new Intent(requireContext(), FundProductsActivity.class);
                startActivity(intent);
            });
        }

        if (menuMyInvestors != null) {
            menuMyInvestors.setOnClickListener(v -> {
                Intent intent = new Intent(requireContext(), MyInvestorsActivity.class);
                startActivity(intent);
            });
        }

        if (menuReserved != null) {
            menuReserved.setOnClickListener(v -> {
                Intent intent = new Intent(requireContext(), MoreMenuActivity.class);
                startActivity(intent);
            });
        }

        fabScrollTop.setOnClickListener(v -> {
            if (nestedScrollView != null) {
                nestedScrollView.smoothScrollTo(0, 0);
            }
        });

        if (nestedScrollView != null) {
            nestedScrollView.setOnScrollChangeListener((NestedScrollView.OnScrollChangeListener) (v, scrollX, scrollY, oldScrollX, oldScrollY) -> {
                if (scrollY > 200) {
                    if (fabScrollTop.getVisibility() != View.VISIBLE) {
                        fabScrollTop.setVisibility(View.VISIBLE);
                    }
                } else {
                    if (fabScrollTop.getVisibility() != View.GONE) {
                        fabScrollTop.setVisibility(View.GONE);
                    }
                }
            });
        }

        rvMyInvestors.setVisibility(View.GONE);
        rvInvestRecords.setVisibility(View.VISIBLE);
        rvMyTransfers.setVisibility(View.GONE);
        rvHoldings.setVisibility(View.GONE);
        rvTTradingNotes.setVisibility(View.GONE);
        layoutHoldingsPlaceholder.setVisibility(View.GONE);
    }

    private void setupTabs() {
        android.util.Log.d("MoreFragment", "开始设置标签页...");

        tabLayout.removeAllTabs();

        tabLayout.addTab(tabLayout.newTab().setText("投资记录"));
        tabLayout.addTab(tabLayout.newTab().setText("炒股笔记"));
        tabLayout.addTab(tabLayout.newTab().setText("做T记录"));
        tabLayout.addTab(tabLayout.newTab().setText("资金记录"));

        android.util.Log.d("MoreFragment", "标签数量: " + tabLayout.getTabCount());

        tabLayout.addOnTabSelectedListener(new TabLayout.OnTabSelectedListener() {
            @Override
            public void onTabSelected(TabLayout.Tab tab) {
                int position = tab.getPosition();
                android.util.Log.d("MoreFragment", "标签被选中: " + position);

                rvMyInvestors.setVisibility(View.GONE);
                rvInvestRecords.setVisibility(View.GONE);
                rvMyTransfers.setVisibility(View.GONE);
                rvHoldings.setVisibility(View.GONE);
                rvTTradingNotes.setVisibility(View.GONE);
                layoutHoldingsPlaceholder.setVisibility(View.GONE);

                switch (position) {
                    case 0:
                        android.util.Log.d("MoreFragment", "=== 显示投资记录 ===");
                        rvInvestRecords.setVisibility(View.VISIBLE);
                        android.util.Log.d("MoreFragment", "rvInvestRecords可见性: " + (rvInvestRecords.getVisibility() == View.VISIBLE));
                        android.util.Log.d("MoreFragment", "fundAdapter数量: " + (fundAdapter != null ? fundAdapter.getItemCount() : 0));
                        break;
                    case 1:
                        android.util.Log.d("MoreFragment", "=== 显示炒股笔记 ===");
                        layoutHoldingsPlaceholder.setVisibility(View.VISIBLE);
                        break;
                    case 2:
                        android.util.Log.d("MoreFragment", "=== 显示做T记录 ===");
                        rvTTradingNotes.setVisibility(View.VISIBLE);
                        loadTTradingNotes();
                        break;
                    case 3:
                        android.util.Log.d("MoreFragment", "显示我发起的资金记录");
                        rvMyTransfers.setVisibility(View.VISIBLE);
                        break;
                }
            }

            @Override
            public void onTabUnselected(TabLayout.Tab tab) {
            }

            @Override
            public void onTabReselected(TabLayout.Tab tab) {
            }
        });

        handler.post(() -> {
            TabLayout.Tab firstTab = tabLayout.getTabAt(0);
            if (firstTab != null) {
                android.util.Log.d("MoreFragment", "手动选择第一个标签页");
                firstTab.select();
            }
        });
    }

    private void setupAdapters() {
        investorAdapter = new InvestorAdapter();
        rvMyInvestors.setLayoutManager(new LinearLayoutManager(requireContext()));
        rvMyInvestors.setAdapter(investorAdapter);

        investorAdapter.setOnEditClickListener(investor -> {
            Intent intent = new Intent(requireContext(), EditInvestorActivity.class);
            intent.putExtra("investor", investor);
            startActivity(intent);
        });

        fundAdapter = new FundAdapter();
        rvInvestRecords.setLayoutManager(new LinearLayoutManager(requireContext()));
        rvInvestRecords.setAdapter(fundAdapter);
        fundAdapter.setOnItemClickListener(item -> {
            Intent intent = new Intent(requireContext(), InvestFundDetailActivity.class);
            intent.putExtra("manager_id", item.getManagerId());
            intent.putExtra("manager_name", item.getDisplayName());
            startActivity(intent);
        });

        personalInvestTransferAdapter = new PersonalInvestTransferAdapter();
        rvMyTransfers.setLayoutManager(new LinearLayoutManager(requireContext()));
        rvMyTransfers.setAdapter(personalInvestTransferAdapter);

        holdingAdapter = new HoldingAdapter();
        rvHoldings.setLayoutManager(new LinearLayoutManager(requireContext()));
        rvHoldings.setAdapter(holdingAdapter);

        tTradingNoteAdapter = new TTradingNoteAdapter();
        rvTTradingNotes.setLayoutManager(new LinearLayoutManager(requireContext()));
        rvTTradingNotes.setAdapter(tTradingNoteAdapter);
    }

    private void loadAllData() {
        android.util.Log.d("MoreFragment", "===== loadAllData 开始 =====");
        loadMyInvestors();
        loadInvestRecords();
        loadMyTransfers();
        loadHoldings();
        android.util.Log.d("MoreFragment", "===== loadAllData 结束 =====");
    }

    public void refreshData() {
        loadDividendData();
        loadAllData();
    }

    @SuppressWarnings("unchecked")
    private void loadHoldings() {
        executor.execute(() -> {
            try {
                android.util.Log.d("MoreFragment", "开始加载交易持仓...");
                ApiResponse<List<Map<String, Object>>> response = ApiService.getHoldings();
                android.util.Log.d("MoreFragment", "交易持仓API响应: " + (response != null));
                if (response != null) {
                    android.util.Log.d("MoreFragment", "交易持仓API响应成功: " + response.isSuccess());
                    android.util.Log.d("MoreFragment", "交易持仓数据: " + (response.getData() != null));
                    if (response.getData() != null) {
                        android.util.Log.d("MoreFragment", "交易持仓数量: " + response.getData().size());
                    }
                }
                if (response != null && response.isSuccess() && response.getData() != null) {
                    List<Holding> holdings = new ArrayList<>();
                    for (Map<String, Object> item : response.getData()) {
                        Holding holding = new Holding();
                        if (item.containsKey("id")) {
                            Object idObj = item.get("id");
                            if (idObj instanceof Number) {
                                holding.setId(((Number) idObj).intValue());
                            }
                        }
                        if (item.containsKey("stock_code")) {
                            holding.setStockCode((String) item.get("stock_code"));
                        }
                        if (item.containsKey("stock_name")) {
                            holding.setStockName((String) item.get("stock_name"));
                        }
                        if (item.containsKey("quantity")) {
                            Object quantityObj = item.get("quantity");
                            if (quantityObj instanceof Number) {
                                holding.setQuantity(((Number) quantityObj).intValue());
                            }
                        }
                        if (item.containsKey("avg_cost")) {
                            Object avgCostObj = item.get("avg_cost");
                            if (avgCostObj instanceof Number) {
                                holding.setAvgCost(((Number) avgCostObj).doubleValue());
                            }
                        }
                        if (item.containsKey("current_price")) {
                            Object priceObj = item.get("current_price");
                            if (priceObj instanceof Number) {
                                holding.setCurrentPrice(((Number) priceObj).doubleValue());
                            }
                        }
                        if (item.containsKey("profit")) {
                            Object profitObj = item.get("profit");
                            if (profitObj instanceof Number) {
                                holding.setProfit(((Number) profitObj).doubleValue());
                            }
                        }
                        if (item.containsKey("profit_percent")) {
                            Object percentObj = item.get("profit_percent");
                            if (percentObj instanceof Number) {
                                holding.setProfitPercent(((Number) percentObj).doubleValue());
                            }
                        }
                        if (item.containsKey("market_value")) {
                            Object valueObj = item.get("market_value");
                            if (valueObj instanceof Number) {
                                holding.setMarketValue(((Number) valueObj).doubleValue());
                            }
                        }
                        holdings.add(holding);
                    }
                    handler.post(() -> {
                        if (holdingAdapter != null) {
                            holdingAdapter.setData(holdings);
                        }
                    });
                }
            } catch (Exception e) {
                android.util.Log.e("MoreFragment", "加载交易持仓失败: ", e);
            }
        });
    }

    @SuppressWarnings("unchecked")
    private void loadMyInvestors() {
        executor.execute(() -> {
            try {
                android.util.Log.d("MoreFragment", "开始加载我的投资人...");
                ApiResponse<List<Map<String, Object>>> response = ApiService.getMyInvestors();
                android.util.Log.d("MoreFragment", "投资人API响应: " + (response != null));
                if (response != null) {
                    android.util.Log.d("MoreFragment", "投资人API响应成功: " + response.isSuccess());
                    android.util.Log.d("MoreFragment", "投资人数据: " + (response.getData() != null));
                    if (response.getData() != null) {
                        android.util.Log.d("MoreFragment", "投资人数量: " + response.getData().size());
                    }
                }
                if (response != null && response.isSuccess() && response.getData() != null) {
                    List<Investor> investors = new ArrayList<>();
                    for (Map<String, Object> item : response.getData()) {
                        Investor investor = new Investor();
                        if (item.containsKey("id")) {
                            Object idObj = item.get("id");
                            if (idObj instanceof Number) {
                                investor.setId(((Number) idObj).intValue());
                            }
                        }
                        if (item.containsKey("investor_id")) {
                            Object investorIdObj = item.get("investor_id");
                            if (investorIdObj instanceof Number) {
                                investor.setInvestorId(((Number) investorIdObj).intValue());
                            }
                        }
                        if (item.containsKey("manager_id")) {
                            Object managerIdObj = item.get("manager_id");
                            if (managerIdObj instanceof Number) {
                                investor.setManagerId(((Number) managerIdObj).intValue());
                            }
                        }
                        if (item.containsKey("username")) {
                            investor.setUsername((String) item.get("username"));
                        }
                        if (item.containsKey("real_name")) {
                            investor.setRealName((String) item.get("real_name"));
                        }
                        if (item.containsKey("phone")) {
                            investor.setPhone((String) item.get("phone"));
                        }
                        if (item.containsKey("email")) {
                            investor.setEmail((String) item.get("email"));
                        }
                        if (item.containsKey("start_date")) {
                            investor.setStartDate((String) item.get("start_date"));
                        }
                        if (item.containsKey("share_ratio")) {
                            Object shareRatioObj = item.get("share_ratio");
                            if (shareRatioObj instanceof Number) {
                                investor.setShareRatio(((Number) shareRatioObj).doubleValue());
                            }
                        }
                        if (item.containsKey("status")) {
                            investor.setStatus((String) item.get("status"));
                        }
                        if (item.containsKey("principal")) {
                            Object principalObj = item.get("principal");
                            if (principalObj instanceof Number) {
                                investor.setPrincipal(((Number) principalObj).doubleValue());
                            }
                        }
                        if (item.containsKey("total_shares")) {
                            Object totalSharesObj = item.get("total_shares");
                            if (totalSharesObj instanceof Number) {
                                investor.setTotalShares(((Number) totalSharesObj).doubleValue());
                            }
                        }
                        if (item.containsKey("total_asset")) {
                            Object totalAssetObj = item.get("total_asset");
                            if (totalAssetObj instanceof Number) {
                                investor.setTotalAsset(((Number) totalAssetObj).doubleValue());
                            }
                        }
                        if (item.containsKey("profit")) {
                            Object profitObj = item.get("profit");
                            if (profitObj instanceof Number) {
                                investor.setProfit(((Number) profitObj).doubleValue());
                            }
                        }
                        if (item.containsKey("created_at")) {
                            investor.setCreatedAt((String) item.get("created_at"));
                        }
                        investors.add(investor);
                    }
                    handler.post(() -> {
                        if (investorAdapter != null) {
                            investorAdapter.setData(investors);
                        }
                    });
                }
            } catch (Exception e) {
                android.util.Log.e("MoreFragment", "加载我的投资人失败: ", e);
            }
        });
    }

    private void loadInvestRecords() {
        executor.execute(() -> {
            try {
                android.util.Log.d("MoreFragment", "开始加载投资记录...");
                ApiResponse<List<Map<String, Object>>> response = ApiService.getInvestRecords();
                android.util.Log.d("MoreFragment", "投资记录API响应: " + (response != null));
                if (response != null) {
                    android.util.Log.d("MoreFragment", "投资记录API响应成功: " + response.isSuccess());
                    android.util.Log.d("MoreFragment", "投资记录数据: " + (response.getData() != null));
                    if (response.getData() != null) {
                        android.util.Log.d("MoreFragment", "投资记录数量: " + response.getData().size());
                    }
                }
                if (response != null && response.isSuccess() && response.getData() != null) {
                    final List<FundRecord> records = new ArrayList<>();
                    for (Map<String, Object> item : response.getData()) {
                        FundRecord record = new FundRecord();
                        if (item.containsKey("investor_id")) {
                            Object idObj = item.get("investor_id");
                            if (idObj instanceof Number) {
                                record.setInvestorId(((Number) idObj).intValue());
                                record.setManagerId(((Number) idObj).intValue());
                            }
                        }
                        if (item.containsKey("username")) {
                            record.setUsername((String) item.get("username"));
                        }
                        if (item.containsKey("real_name")) {
                            record.setRealName((String) item.get("real_name"));
                        }
                        if (item.containsKey("product_id")) {
                            record.setProductId((String) item.get("product_id"));
                            record.setProductName((String) item.get("product_id"));
                        }
                        if (item.containsKey("principal")) {
                            Object principalObj = item.get("principal");
                            if (principalObj instanceof Number) {
                                record.setPrincipal(((Number) principalObj).doubleValue());
                            }
                        }
                        if (item.containsKey("shares")) {
                            Object sharesObj = item.get("shares");
                            if (sharesObj instanceof Number) {
                                record.setShares(((Number) sharesObj).doubleValue());
                            }
                        }
                        if (item.containsKey("total_asset")) {
                            Object totalAssetObj = item.get("total_asset");
                            if (totalAssetObj instanceof Number) {
                                record.setTotalAsset(((Number) totalAssetObj).doubleValue());
                            }
                        }
                        if (item.containsKey("profit")) {
                            Object profitObj = item.get("profit");
                            if (profitObj instanceof Number) {
                                record.setProfit(((Number) profitObj).doubleValue());
                            }
                        }
                        records.add(record);
                    }
                    handler.post(() -> {
                        if (fundAdapter != null) {
                            fundAdapter.setData(records);
                        }
                    });
                }
            } catch (Exception e) {
                android.util.Log.e("MoreFragment", "加载投资记录失败: ", e);
            }
        });
    }

    @SuppressWarnings("unchecked")
    private void loadMyTransfers() {
        executor.execute(() -> {
            try {
                android.util.Log.d("MoreFragment", "开始加载资金记录...");
                ApiResponse<Map<String, Object>> response = ApiService.getMyFundTransfers("", "", "", "", 1);
                android.util.Log.d("MoreFragment", "资金记录API响应: " + (response != null));
                if (response != null && response.isSuccess() && response.getData() != null) {
                    Map<String, Object> data = response.getData();
                    List<Map<String, Object>> transfersList = (List<Map<String, Object>>) data.get("transfers");
                    if (transfersList != null) {
                        List<PersonalInvestTransfer> transfers = new ArrayList<>();
                        for (Map<String, Object> item : transfersList) {
                            PersonalInvestTransfer transfer = new PersonalInvestTransfer();
                            if (item.containsKey("id")) {
                                Object idObj = item.get("id");
                                if (idObj instanceof Number) {
                                    transfer.setId(((Number) idObj).intValue());
                                }
                            }
                            
                            String transferType = (String) item.get("transfer_type");
                            if (transferType != null) {
                                transfer.setTransferType(transferType);
                                transfer.setDisplayType(transferType);
                            }
                            
                            Object amountObj = item.get("amount");
                            if (amountObj instanceof Number) {
                                transfer.setAmount(((Number) amountObj).doubleValue());
                            }
                            
                            Object sharesObj = item.get("shares");
                            if (sharesObj instanceof Number) {
                                transfer.setShares(((Number) sharesObj).doubleValue());
                            }
                            
                            Object pricePerShareObj = item.get("price_per_share");
                            if (pricePerShareObj instanceof Number) {
                                transfer.setPricePerShare(((Number) pricePerShareObj).doubleValue());
                            }
                            
                            Object remainingSharesObj = item.get("remaining_shares");
                            if (remainingSharesObj instanceof Number) {
                                transfer.setRemainingShares(((Number) remainingSharesObj).doubleValue());
                            }
                            
                            transfer.setTransferDate((String) item.get("transfer_date"));
                            transfer.setNotes((String) item.get("notes"));
                            
                            Object confirmedObj = item.get("confirmed");
                            if (confirmedObj instanceof Number) {
                                transfer.setConfirmed(((Number) confirmedObj).intValue());
                            }
                            
                            transfer.setFromName((String) item.get("from_name"));
                            transfer.setToName((String) item.get("to_name"));
                            
                            transfer.setCreatedAt((String) item.get("created_at"));
                            transfer.setProductId((String) item.get("product_id"));
                            
                            Object productNameObj = item.get("product_name");
                            if (productNameObj != null) {
                                transfer.setProductName((String) productNameObj);
                            } else {
                                transfer.setProductName((String) item.get("product_id"));
                            }
                            
                            transfers.add(transfer);
                        }
                        handler.post(() -> {
                            if (personalInvestTransferAdapter != null) {
                                personalInvestTransferAdapter.setData(transfers);
                            }
                        });
                    }
                }
            } catch (Exception e) {
                android.util.Log.e("MoreFragment", "加载资金记录失败: ", e);
            }
        });
    }

    @SuppressWarnings("unchecked")
    private void loadDividendData() {
        executor.execute(() -> {
            try {
                android.util.Log.d("MoreFragment", "开始加载分红数据...");
                ApiResponse<Map<String, Object>> response = ApiService.getMyDividends();
                if (response != null && response.isSuccess() && response.getData() != null) {
                    Map<String, Object> data = response.getData();
                    double totalAsset = ((Number) data.getOrDefault("total_asset", 0)).doubleValue();
                    double profit = ((Number) data.getOrDefault("profit", 0)).doubleValue();
                    double netValueTotal = ((Number) data.getOrDefault("net_value_total", 0)).doubleValue();
                    double investorTotal = ((Number) data.getOrDefault("investor_total", 0)).doubleValue();

                    handler.post(() -> {
                        tvDividendTotalAsset.setText(FormatUtils.formatMoney(totalAsset));
                        tvDividendProfit.setText(FormatUtils.formatMoneyWithSign(profit));
                        tvDividendProfit.setTextColor((int) FormatUtils.getColorByValue(profit));
                        tvDividendNetValueTotal.setText("净值总资产: " + FormatUtils.formatMoney(netValueTotal));
                        tvDividendInvestorTotal.setText("投资人总资产: " + FormatUtils.formatMoney(investorTotal));
                    });
                }
            } catch (Exception e) {
                android.util.Log.e("MoreFragment", "加载分红数据失败: ", e);
            }
        });
    }

    @SuppressWarnings("unchecked")
    private void loadTTradingNotes() {
        executor.execute(() -> {
            try {
                android.util.Log.d("MoreFragment", "开始加载做T记录...");
                ApiResponse<Map<String, Object>> response = ApiService.getTTradingNotes();
                if (response != null && response.isSuccess() && response.getData() != null) {
                    Map<String, Object> data = response.getData();
                    List<Map<String, Object>> notesList = (List<Map<String, Object>>) data.get("notes");
                    if (notesList != null) {
                        List<TTradingNote> notes = new ArrayList<>();
                        for (Map<String, Object> item : notesList) {
                            TTradingNote note = new TTradingNote();
                            if (item.containsKey("id")) {
                                Object idObj = item.get("id");
                                if (idObj instanceof Number) {
                                    note.setId(((Number) idObj).intValue());
                                }
                            }
                            if (item.containsKey("user_id")) {
                                Object userIdObj = item.get("user_id");
                                if (userIdObj instanceof Number) {
                                    note.setUserId(((Number) userIdObj).intValue());
                                }
                            }
                            if (item.containsKey("stock_code")) {
                                note.setStockCode((String) item.get("stock_code"));
                            }
                            if (item.containsKey("stock_name")) {
                                note.setStockName((String) item.get("stock_name"));
                            }
                            if (item.containsKey("title")) {
                                note.setTitle((String) item.get("title"));
                            }
                            if (item.containsKey("content")) {
                                note.setContent((String) item.get("content"));
                            }
                            if (item.containsKey("tags")) {
                                note.setTags((String) item.get("tags"));
                            }
                            if (item.containsKey("status")) {
                                Object statusObj = item.get("status");
                                if (statusObj instanceof Number) {
                                    note.setStatus(((Number) statusObj).intValue());
                                }
                            }
                            if (item.containsKey("created_at")) {
                                note.setCreatedAt((String) item.get("created_at"));
                            }
                            if (item.containsKey("updated_at")) {
                                note.setUpdatedAt((String) item.get("updated_at"));
                            }
                            notes.add(note);
                        }
                        handler.post(() -> {
                            if (tTradingNoteAdapter != null) {
                                tTradingNoteAdapter.setData(notes);
                            }
                        });
                    }
                }
            } catch (Exception e) {
                android.util.Log.e("MoreFragment", "加载做T记录失败: ", e);
            }
        });
    }

    @Override
    public void onDestroy() {
        super.onDestroy();
        if (executor != null) {
            executor.shutdown();
        }
    }
}
